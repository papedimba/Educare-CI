<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/** Appel par classe/groupe. Pas de motif libre (pourrait révéler une donnée de santé). */
final class AttendanceService
{
    public const STATUSES = ['PRESENT' => 'Présent', 'ABSENT' => 'Absent', 'RETARD' => 'Retard', 'EXCUSE' => 'Excusé'];

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> classes/groupes actifs que l'acteur peut appeler */
    public function groups(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('g.antenne_id');
        $sql = "SELECT g.uuid, g.name, g.kind, y.label AS year_label, a.name AS antenne_name FROM classes_groups g
                JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE g.is_active = 1 AND $cond";
        if (!$actor->can('attendance.manage_all')) {
            $sql .= ' AND EXISTS (SELECT 1 FROM class_group_staff s WHERE s.class_group_id = g.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY y.start_date DESC, a.name, g.name', $p);
    }

    /** @return array<string,mixed> */
    private function group(Actor $actor, string $uuid): array
    {
        $g = $this->db->one('SELECT * FROM classes_groups WHERE uuid = ? AND is_active = 1', [$uuid]);
        if ($g === null || !$actor->scope->allows((int) $g['antenne_id'])) {
            throw HttpException::notFound();
        }
        if (!$actor->can('attendance.manage_all')
            && (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $actor->id]) === 0) {
            throw HttpException::notFound(); // classe non assignée : indiscernable d'une classe inexistante
        }
        return $g;
    }

    /** @return array{group:array<string,mixed>,rows:list<array<string,mixed>>} */
    public function sheet(Actor $actor, string $groupUuid, string $date): array
    {
        $g = $this->group($actor, $groupUuid);
        $this->assertDate($date);
        $rows = $this->db->all(
            "SELECT c.uuid, c.matricule, c.last_name, c.first_name, at.status, at.minutes_late
             FROM enrollments e JOIN children c ON c.id = e.child_id
             LEFT JOIN attendance_sessions s ON s.class_group_id = e.class_group_id AND s.att_date = ?
             LEFT JOIN attendances at ON at.session_id = s.id AND at.child_id = c.id
             WHERE e.class_group_id = ? AND e.status = 'ACTIVE' AND c.status = 'INSCRIT' ORDER BY c.last_name, c.first_name",
            [$date, $g['id']]
        );
        return ['group' => $g, 'rows' => $rows];
    }

    private function assertDate(string $date): void
    {
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false) {
            throw new ValidationException(['date' => 'Date invalide.']);
        }
    }

    /** @param array<string,string> $status childUuid => statut @param array<string,string> $late childUuid => minutes */
    public function save(Actor $actor, string $groupUuid, string $date, array $status, array $late, Request $request): void
    {
        $g = $this->group($actor, $groupUuid);
        $this->assertDate($date);
        $today = gmdate('Y-m-d');
        if ($date > $today) {
            throw new ValidationException(['date' => 'On ne peut pas faire l\'appel dans le futur.']);
        }
        if (!$actor->can('attendance.manage_all') && $date < gmdate('Y-m-d', strtotime('-7 days'))) {
            throw new ValidationException(['date' => 'Appel modifiable sur 7 jours glissants (au-delà : la direction).']);
        }
        $this->db->transaction(function () use ($actor, $g, $date, $status, $late, $request): void {
            $enrolled = $this->db->all("SELECT c.id, c.uuid FROM enrollments e JOIN children c ON c.id = e.child_id WHERE e.class_group_id = ? AND e.status = 'ACTIVE' AND c.status = 'INSCRIT'", [$g['id']]);
            $now = gmdate('Y-m-d H:i:s');
            $this->db->execute('INSERT INTO attendance_sessions (uuid, class_group_id, att_date, taken_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE taken_by = VALUES(taken_by), updated_at = VALUES(updated_at)', [Uuid::v4(), $g['id'], $date, $actor->id, $now, $now]);
            $sid = (int) $this->db->value('SELECT id FROM attendance_sessions WHERE class_group_id = ? AND att_date = ? FOR UPDATE', [$g['id'], $date]);
            foreach ($status as $cu => $st) {
                $child = null;
                foreach ($enrolled as $e) {
                    if ($e['uuid'] === $cu) {
                        $child = $e;
                    }
                }
                if ($child === null || !isset(self::STATUSES[$st])) {
                    throw new ValidationException(['attendance' => 'Enfant ou statut invalide pour cette classe.']);
                }
                $min = $st === 'RETARD' ? max(1, min(480, (int) ($late[$cu] ?? 0))) : null;
                $this->db->execute(
                    'INSERT INTO attendances (session_id, child_id, status, minutes_late) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), minutes_late = VALUES(minutes_late)',
                    [$sid, $child['id'], $st, $min]
                );
            }
            $this->audit->log('attendance.saved', $actor->id, 'class_group', $g['uuid'], null, ['date' => $date, 'count' => count($status)], (int) $g['antenne_id'], $request);
        });
    }
}
