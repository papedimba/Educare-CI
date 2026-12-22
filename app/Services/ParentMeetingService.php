<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Time;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Portal\NotificationService;

/**
 * Réunion collective des parents : toute une antenne, ou une classe. Les familles concernées sont calculées à chaque accès
 * (lien actif, enfant admis ou inscrit, droit « portal.appointments.view ») ; aucune famille ne voit les autres.
 */
final class ParentMeetingService
{
    public const RESPONSES = ['OUI' => 'Je viendrai', 'NON' => 'Je ne viendrai pas'];

    /** Responsables concernés par une réunion (paramètres : antenne_id, class_group_id, class_group_id). */
    private const ELIGIBLE = "FROM child_guardians cg
        JOIN guardians g ON g.id = cg.guardian_id
        JOIN children c ON c.id = cg.child_id AND c.status IN ('ADMIS', 'INSCRIT')
        JOIN guardian_permissions gp ON gp.child_guardian_id = cg.id AND gp.permission_code = 'portal.appointments.view' AND gp.granted = 1 AND gp.valid_to IS NULL
        WHERE cg.valid_to IS NULL AND c.current_antenne_id = ?
          AND (? IS NULL OR EXISTS (SELECT 1 FROM enrollments e WHERE e.child_id = c.id AND e.class_group_id = ? AND e.status = 'ACTIVE'))";

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit, private readonly NotificationService $notifications)
    {
    }

    /** @return list<array<string,mixed>> classes et groupes actifs du périmètre, pour le formulaire */
    public function groups(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('g.antenne_id');
        return $this->db->all("SELECT g.uuid, g.name, a.name AS antenne FROM classes_groups g JOIN antennes a ON a.id = g.antenne_id WHERE g.is_active = 1 AND $cond ORDER BY a.name, g.name", $p);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor);
        $e = [];
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $group = null;
        if (($in['group'] ?? '') !== '') {
            $group = $this->db->one('SELECT id FROM classes_groups WHERE uuid = ? AND antenne_id = ? AND is_active = 1', [(string) $in['group'], $antenne['id']]);
            if ($group === null) {
                $e['group'] = "Cette classe n'appartient pas à l'antenne choisie.";
            }
        }
        $title = trim((string) ($in['title'] ?? ''));
        $location = trim((string) ($in['location'] ?? ''));
        $description = trim((string) ($in['description'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $e['title'] = 'Titre de 3 à 150 caractères.';
        }
        if (mb_strlen($location) > 150 || mb_strlen($description) > 1000) {
            $e['description'] = 'Lieu : 150 caractères maximum ; message : 1000 maximum.';
        }
        $start = Time::localToUtc((string) ($in['starts_at'] ?? ''));
        $end = Time::localToUtc((string) ($in['ends_at'] ?? ''));
        if ($start === null || $end === null || $end <= $start || strtotime($end) - strtotime($start) > 8 * 3600) {
            $e['starts_at'] = 'Dates invalides : la fin doit suivre le début (8 heures maximum).';
        } elseif ($start < gmdate('Y-m-d H:i:s')) {
            $e['starts_at'] = 'La réunion doit être dans le futur.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($actor, $antenne, $group, $title, $location, $description, $start, $end, $uuid, $now, $request): void {
            $this->db->insert('parent_meetings', [
                'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'class_group_id' => $group['id'] ?? null, 'title' => $title, 'location' => $location,
                'description' => $description, 'starts_at' => $start, 'ends_at' => $end, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $sent = $this->notifyFamilies((int) $antenne['id'], $group === null ? null : (int) $group['id'], 'Réunion des parents', 'Une réunion des parents est programmée. Consultez la date et répondez dans votre espace parent.');
            $this->audit->log('parent_meeting.created', $actor->id, 'parent_meeting', $uuid, null, ['notified' => $sent], (int) $antenne['id'], $request);
        });
        return $uuid;
    }

    /** @return list<array<string,mixed>> réunions du périmètre, les plus récentes d'abord */
    public function list(Actor $actor): array
    {
        $this->need($actor);
        [$cond, $p] = $actor->scope->sql('m.antenne_id');
        return $this->db->all(
            "SELECT m.uuid, m.title, m.starts_at, m.status, a.name AS antenne, g.name AS group_name,
                    (SELECT COUNT(*) FROM parent_meeting_responses r WHERE r.meeting_id = m.id AND r.response = 'OUI') AS yes_count,
                    (SELECT COUNT(*) FROM parent_meeting_responses r WHERE r.meeting_id = m.id AND r.response = 'NON') AS no_count
             FROM parent_meetings m JOIN antennes a ON a.id = m.antenne_id LEFT JOIN classes_groups g ON g.id = m.class_group_id
             WHERE $cond ORDER BY m.starts_at DESC LIMIT 100",
            $p
        );
    }

    /** @return array<string,mixed> réunion + responsables concernés et leurs réponses (aucun nom d'enfant) */
    public function show(Actor $actor, string $uuid): array
    {
        $m = $this->find($actor, $uuid);
        $m['families'] = $this->db->all(
            'SELECT DISTINCT g.id, g.last_name, g.first_name, g.user_id, r.response, r.responded_at ' . str_replace(
                'WHERE cg.valid_to',
                'LEFT JOIN parent_meeting_responses r ON r.meeting_id = ? AND r.guardian_id = g.id WHERE cg.valid_to',
                self::ELIGIBLE
            ) . ' ORDER BY g.last_name, g.first_name',
            [$m['id'], $m['antenne_id'], $m['class_group_id'], $m['class_group_id']]
        );
        return $m;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $m = $this->find($actor, $uuid);
        $this->db->transaction(function () use ($actor, $m, $uuid, $request): void {
            if ($this->db->execute("UPDATE parent_meetings SET status = 'ANNULEE', updated_at = ? WHERE id = ? AND status = 'PLANIFIEE' AND starts_at > ?", [gmdate('Y-m-d H:i:s'), $m['id'], gmdate('Y-m-d H:i:s')]) !== 1) {
                throw new ValidationException(['meeting' => 'Seule une réunion planifiée et à venir peut être annulée.']);
            }
            $this->notifyFamilies((int) $m['antenne_id'], $m['class_group_id'] === null ? null : (int) $m['class_group_id'], 'Réunion des parents annulée', 'Une réunion des parents a été annulée. Consultez votre espace parent.');
            $this->audit->log('parent_meeting.cancelled', $actor->id, 'parent_meeting', $uuid, null, null, (int) $m['antenne_id'], $request);
        });
    }

    /** Réunions à venir visibles pour l'enfant du lien (droit vérifié par PortalAccess). @param array<string,mixed> $link @return list<array<string,mixed>> */
    public function upcomingFor(array $link): array
    {
        if (!in_array($link['status'], ['ADMIS', 'INSCRIT'], true)) {
            return [];
        }
        return $this->db->all(
            "SELECT m.uuid, m.title, m.location, m.description, m.starts_at, m.ends_at, m.status, r.response
             FROM parent_meetings m LEFT JOIN parent_meeting_responses r ON r.meeting_id = m.id AND r.guardian_id = ?
             WHERE m.antenne_id = ? AND m.ends_at >= ?
               AND (m.class_group_id IS NULL OR EXISTS (SELECT 1 FROM enrollments e WHERE e.child_id = ? AND e.class_group_id = m.class_group_id AND e.status = 'ACTIVE'))
             ORDER BY m.starts_at LIMIT 20",
            [$link['guardian']['id'], $link['current_antenne_id'], gmdate('Y-m-d H:i:s'), $link['child_id']]
        );
    }

    /** @param array<string,mixed> $link */
    public function respond(array $link, int $userId, string $uuid, string $response, Request $request): void
    {
        if (!isset(self::RESPONSES[$response])) {
            throw new ValidationException(['response' => 'Réponse invalide.']);
        }
        $visible = null;
        foreach ($this->upcomingFor($link) as $m) {
            if (hash_equals((string) $m['uuid'], $uuid)) {
                $visible = $m;
            }
        }
        if ($visible === null) {
            throw HttpException::notFound();
        }
        if ($visible['status'] !== 'PLANIFIEE' || $visible['starts_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new ValidationException(['response' => 'Les réponses sont closes pour cette réunion.']);
        }
        $this->db->execute(
            'INSERT INTO parent_meeting_responses (meeting_id, guardian_id, response, responded_at) SELECT id, ?, ?, ? FROM parent_meetings WHERE uuid = ?
             ON DUPLICATE KEY UPDATE response = VALUES(response), responded_at = VALUES(responded_at)',
            [$link['guardian']['id'], $response, gmdate('Y-m-d H:i:s'), $uuid]
        );
        $this->audit->log('parent_meeting.responded', $userId, 'parent_meeting', $uuid, null, ['response' => $response], (int) $link['current_antenne_id'], $request);
    }

    private function notifyFamilies(int $antenneId, ?int $groupId, string $subject, string $body): int
    {
        $rows = $this->db->all(
            'SELECT g.user_id, MIN(c.uuid) AS child_uuid ' . str_replace(
                'WHERE cg.valid_to',
                "JOIN guardian_permissions gn ON gn.child_guardian_id = cg.id AND gn.permission_code = 'portal.notifications.receive' AND gn.granted = 1 AND gn.valid_to IS NULL WHERE cg.valid_to",
                self::ELIGIBLE
            ) . ' AND g.user_id IS NOT NULL GROUP BY g.user_id',
            [$antenneId, $groupId, $groupId]
        );
        foreach ($rows as $r) {
            $this->notifications->notifyUser((int) $r['user_id'], $subject, $body, '/portal/children/' . $r['child_uuid'] . '/appointments');
        }
        return count($rows);
    }

    /** @return array<string,mixed> */
    private function find(Actor $actor, string $uuid): array
    {
        $this->need($actor);
        $m = $this->db->one(
            'SELECT m.*, a.name AS antenne, g.name AS group_name FROM parent_meetings m JOIN antennes a ON a.id = m.antenne_id LEFT JOIN classes_groups g ON g.id = m.class_group_id WHERE m.uuid = ?',
            [$uuid]
        );
        if ($m === null || !$actor->scope->allows((int) $m['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $m;
    }

    private function need(Actor $actor): void
    {
        if (!$actor->can('appointments.manage')) {
            throw HttpException::forbidden();
        }
    }
}
