<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Emploi du temps hebdomadaire par classe/groupe et affectation du personnel aux classes (class_group_staff, qui conditionne
 * aussi l'appel des présences). Les créneaux hebdomadaires sont distincts des séances datées ; le recoupement des deux est différé.
 */
final class TimetableService
{
    public const WEEKDAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    public function __construct(private readonly Database $db, private readonly AccessControl $access, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> classes/groupes que l'acteur peut consulter */
    public function groups(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('g.antenne_id');
        $sql = "SELECT g.uuid, g.name, g.kind, y.label AS year_label, a.name AS antenne_name FROM classes_groups g
                JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE g.is_active = 1 AND $cond";
        if (!$actor->can('timetable.manage')) {
            $sql .= ' AND EXISTS (SELECT 1 FROM class_group_staff s WHERE s.class_group_id = g.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY y.start_date DESC, a.name, g.name LIMIT 300', $p);
    }

    /** @return array<string,mixed> classe consultable, sinon 404 (classe non affectée = indiscernable d'une classe inexistante) */
    public function group(Actor $actor, string $uuid): array
    {
        $g = $this->db->one('SELECT g.*, y.label AS year_label, a.name AS antenne_name FROM classes_groups g JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE g.uuid = ? AND g.is_active = 1', [$uuid]);
        if ($g === null || !$actor->scope->allows((int) $g['antenne_id'])) {
            throw HttpException::notFound();
        }
        if (!$actor->can('timetable.manage')
            && (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $actor->id]) === 0) {
            throw HttpException::notFound();
        }
        return $g;
    }

    /** @return list<array<string,mixed>> */
    public function slots(array $group): array
    {
        return $this->db->all(
            'SELECT t.*, r.name AS room_name, u.display_name AS staff_name FROM timetable_slots t LEFT JOIN rooms r ON r.id = t.room_id LEFT JOIN users u ON u.id = t.staff_id
             WHERE t.class_group_id = ? ORDER BY t.weekday, t.start_time',
            [$group['id']]
        );
    }

    /** @return list<array<string,mixed>> */
    public function staff(array $group): array
    {
        return $this->db->all('SELECT u.uuid, u.display_name FROM class_group_staff s JOIN users u ON u.id = s.user_id WHERE s.class_group_id = ? ORDER BY u.display_name', [$group['id']]);
    }

    /** @return list<array<string,mixed>> personnel affectable (antenne de la classe) */
    public function assignable(array $group): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows((int) $group['antenne_id'])) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function rooms(array $group): array
    {
        return $this->db->all('SELECT uuid, name FROM rooms WHERE antenne_id = ? AND is_active = 1 ORDER BY name', [$group['antenne_id']]);
    }

    private function manage(Actor $actor, string $groupUuid): array
    {
        if (!$actor->can('timetable.manage')) {
            throw HttpException::forbidden();
        }
        return $this->group($actor, $groupUuid);
    }

    public function assign(Actor $actor, string $groupUuid, string $userUuid, Request $request): void
    {
        $g = $this->manage($actor, $groupUuid);
        $u = $this->db->one("SELECT * FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$userUuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $g['antenne_id'])) {
            throw new ValidationException(['staff' => 'Membre du personnel invalide pour cette antenne.']);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $u['id']]) > 0) {
            throw new ValidationException(['staff' => 'Déjà affecté(e) à cette classe.']);
        }
        $this->db->insert('class_group_staff', ['class_group_id' => $g['id'], 'user_id' => $u['id']]);
        $this->audit->log('group.staff_assigned', $actor->id, 'class_group', $g['uuid'], null, ['user' => $u['uuid']], (int) $g['antenne_id'], $request);
    }

    public function unassign(Actor $actor, string $groupUuid, string $userUuid, Request $request): void
    {
        $g = $this->manage($actor, $groupUuid);
        $u = $this->db->one('SELECT id, uuid FROM users WHERE uuid = ?', [$userUuid]);
        if ($u === null || $this->db->execute('DELETE FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $u['id']]) === 0) {
            throw HttpException::notFound();
        }
        $this->audit->log('group.staff_removed', $actor->id, 'class_group', $g['uuid'], ['user' => $u['uuid']], null, (int) $g['antenne_id'], $request);
    }

    /** @param array<string,mixed> $in */
    public function addSlot(Actor $actor, string $groupUuid, array $in, Request $request): string
    {
        $g = $this->manage($actor, $groupUuid);
        $errors = [];
        $weekday = (int) ($in['weekday'] ?? 0);
        if (!isset(self::WEEKDAYS[$weekday])) {
            $errors['weekday'] = 'Jour invalide.';
        }
        $start = $this->time((string) ($in['start_time'] ?? ''));
        $end = $this->time((string) ($in['end_time'] ?? ''));
        if ($start === null || $end === null || $end <= $start) {
            $errors['start_time'] = 'Horaires invalides (la fin doit suivre le début).';
        }
        $subject = trim((string) ($in['subject'] ?? ''));
        if ($subject === '' || mb_strlen($subject) > 80) {
            $errors['subject'] = 'Matière / activité obligatoire (80 caractères maximum).';
        }
        $room = null;
        if (($in['room'] ?? '') !== '') {
            $room = $this->db->one('SELECT * FROM rooms WHERE uuid = ? AND is_active = 1', [(string) $in['room']]);
            if ($room === null || (int) $room['antenne_id'] !== (int) $g['antenne_id']) {
                $errors['room'] = 'Salle invalide pour cette antenne.';
            }
        }
        $staff = null;
        if (($in['staff'] ?? '') !== '') {
            $staff = $this->db->one("SELECT * FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [(string) $in['staff']]);
            if ($staff === null || !$this->access->scopeFor((int) $staff['id'])->allows((int) $g['antenne_id'])) {
                $errors['staff'] = 'Intervenant invalide pour cette antenne.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $g, $weekday, $start, $end, $subject, $room, $staff, $uuid, $request): void {
            // Verrous ordonnés : intervenant -> salle -> classe.
            if ($staff !== null) {
                $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$staff['id']]);
            }
            if ($room !== null) {
                $this->db->one('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$room['id']]);
            }
            $this->db->one('SELECT id FROM classes_groups WHERE id = ? FOR UPDATE', [$g['id']]);
            $ov = 'weekday = ? AND start_time < ? AND end_time > ?';
            $p = [$weekday, $end, $start];
            if ((int) $this->db->value("SELECT COUNT(*) FROM timetable_slots WHERE class_group_id = ? AND $ov", [$g['id'], ...$p]) > 0) {
                throw new ValidationException(['start_time' => 'Conflit : la classe a déjà un créneau à cet horaire.']);
            }
            if ($staff !== null && (int) $this->db->value("SELECT COUNT(*) FROM timetable_slots WHERE staff_id = ? AND $ov", [$staff['id'], ...$p]) > 0) {
                throw new ValidationException(['staff' => 'Conflit : l\'intervenant a déjà un créneau à cet horaire.']);
            }
            if ($room !== null && (int) $this->db->value("SELECT COUNT(*) FROM timetable_slots WHERE room_id = ? AND $ov", [$room['id'], ...$p]) > 0) {
                throw new ValidationException(['room' => 'Conflit : la salle est déjà occupée à cet horaire.']);
            }
            $this->db->insert('timetable_slots', [
                'uuid' => $uuid, 'class_group_id' => $g['id'], 'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end,
                'room_id' => $room['id'] ?? null, 'staff_id' => $staff['id'] ?? null, 'subject' => $subject, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->audit->log('timetable.slot_added', $actor->id, 'timetable_slot', $uuid, null, ['group' => $g['uuid'], 'weekday' => $weekday, 'start' => $start, 'end' => $end], (int) $g['antenne_id'], $request);
        });
        return $uuid;
    }

    public function deleteSlot(Actor $actor, string $slotUuid, Request $request): string
    {
        $s = $this->db->one('SELECT t.*, g.uuid AS group_uuid, g.antenne_id FROM timetable_slots t JOIN classes_groups g ON g.id = t.class_group_id WHERE t.uuid = ?', [$slotUuid]);
        if ($s === null || !$actor->scope->allows((int) $s['antenne_id'])) {
            throw HttpException::notFound();
        }
        if (!$actor->can('timetable.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->execute('DELETE FROM timetable_slots WHERE id = ?', [$s['id']]);
        $this->audit->log('timetable.slot_removed', $actor->id, 'timetable_slot', $slotUuid, ['group' => $s['group_uuid'], 'weekday' => (int) $s['weekday']], null, (int) $s['antenne_id'], $request);
        return (string) $s['group_uuid'];
    }

    private function time(string $t): ?string
    {
        $o = \DateTimeImmutable::createFromFormat('!H:i', $t);
        return $o !== false && $o->format('H:i') === $t ? $t . ':00' : null;
    }
}
