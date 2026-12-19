<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Time;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/** Rendez-vous internes (réunion parents, bilan, synthèse d'équipe, administratif). Les demandes côté parent arriveront en Phase 5. */
final class AppointmentService
{
    public const PURPOSE = 'appointment';
    public const KINDS = ['REUNION_PARENTS' => 'Réunion avec les parents', 'BILAN' => 'Bilan', 'SYNTHESE_EQUIPE' => 'Synthèse d\'équipe', 'ADMINISTRATIF' => 'Administratif'];
    private const NEEDS_CHILD = ['REUNION_PARENTS', 'BILAN'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly AccessControl $access,
        private readonly PlanningGuard $guard,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $errors = [];
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $kind = (string) ($in['kind'] ?? '');
        if (!isset(self::KINDS[$kind])) {
            $errors['kind'] = 'Type invalide.';
        }
        $start = Time::localToUtc((string) ($in['starts_at'] ?? ''));
        $end = Time::localToUtc((string) ($in['ends_at'] ?? ''));
        if ($start === null || $end === null) {
            $errors['starts_at'] = 'Dates et heures invalides.';
        } elseif ($end <= $start || strtotime($end) - strtotime($start) > 8 * 3600) {
            $errors['ends_at'] = 'La fin doit suivre le début (8 heures max).';
        } elseif ($start < gmdate('Y-m-d H:i:s')) {
            $errors['starts_at'] = 'Le rendez-vous doit être dans le futur.';
        }
        $room = null;
        if (($in['room'] ?? '') !== '') {
            $room = $this->db->one('SELECT * FROM rooms WHERE uuid = ? AND is_active = 1', [(string) $in['room']]);
            if ($room === null || (int) $room['antenne_id'] !== (int) $antenne['id']) {
                $errors['room'] = 'Salle invalide pour cette antenne.';
            }
        }
        $child = null;
        if (($in['child'] ?? '') !== '') {
            $child = $this->db->one('SELECT * FROM children WHERE uuid = ?', [(string) $in['child']]);
            if ($child === null || (int) $child['current_antenne_id'] !== (int) $antenne['id'] || !$actor->scope->allows((int) $child['current_antenne_id'])
                || !in_array($child['status'], ['ADMIS', 'INSCRIT'], true)) {
                $errors['child'] = 'Enfant invalide pour cette antenne.';
            } elseif (!$actor->can('children.view') && (int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE child_id = ? AND user_id = ? AND valid_to IS NULL', [$child['id'], $actor->id]) === 0) {
                $errors['child'] = 'Enfant invalide pour cette antenne.'; // indiscernable d'un enfant inexistant
            }
        } elseif (in_array($kind, self::NEEDS_CHILD, true)) {
            $errors['child'] = 'Ce type de rendez-vous concerne un enfant.';
        }
        $participants = [];
        foreach (array_unique(array_filter((array) ($in['participants'] ?? []), 'is_string')) as $pu) {
            $u = $this->db->one("SELECT * FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$pu]);
            if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $antenne['id'])) {
                $errors['participants'] = 'Participant invalide pour cette antenne.';
                break;
            }
            $participants[(int) $u['id']] = $u;
        }
        $participants[$actor->id] ??= ['id' => $actor->id];
        if (count($participants) > 30) {
            $errors['participants'] = '30 participants maximum.';
        }
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 2000) {
            $errors['note'] = 'Note trop longue (2000 caractères).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $userIds = array_keys($participants);
        sort($userIds);
        $this->db->transaction(function () use ($actor, $antenne, $kind, $start, $end, $room, $child, $userIds, $note, $uuid, $request): void {
            foreach ($userIds as $uid) {
                $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$uid]);
            }
            if ($room !== null) {
                $this->db->one('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$room['id']]);
            }
            if ($child !== null) {
                $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$child['id']]);
            }
            $this->guard->assertFree($userIds, $room === null ? null : (int) $room['id'], $child === null ? [] : [(int) $child['id']], $start, $end);
            $now = gmdate('Y-m-d H:i:s');
            $id = $this->db->insert('appointments', [
                'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'room_id' => $room['id'] ?? null, 'kind' => $kind, 'starts_at' => $start, 'ends_at' => $end,
                'status' => 'CONFIRME', 'child_id' => $child['id'] ?? null, 'organizer_id' => $actor->id,
                'note_enc' => $note === '' ? null : $this->crypto->encrypt($note, self::PURPOSE), 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($userIds as $uid) {
                $this->db->insert('appointment_participants', ['appointment_id' => $id, 'user_id' => $uid]);
            }
            $this->audit->log('appointment.created', $actor->id, 'appointment', $uuid, null, ['kind' => $kind, 'starts_at' => $start, 'participants' => count($userIds)], (int) $antenne['id'], $request);
        });
        return $uuid;
    }

    /** @return list<array<string,mixed>> personnel de l'antenne pouvant être invité */
    public function staff(int $antenneId): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows($antenneId) && $this->access->can((int) $u['id'], 'appointments.view')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> enfants que l'acteur peut associer à un rendez-vous */
    public function children(Actor $actor, int $antenneId): array
    {
        if ($actor->can('children.view')) {
            return $this->db->all("SELECT uuid, matricule, last_name, first_name FROM children WHERE current_antenne_id = ? AND status IN ('ADMIS','INSCRIT') ORDER BY last_name, first_name LIMIT 500", [$antenneId]);
        }
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.last_name, c.first_name FROM child_care_team t JOIN children c ON c.id = t.child_id
             WHERE t.user_id = ? AND t.valid_to IS NULL AND c.current_antenne_id = ? AND c.status IN ('ADMIS','INSCRIT') ORDER BY c.last_name, c.first_name",
            [$actor->id, $antenneId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function listBetween(Actor $actor, string $fromDate, string $toDate): array
    {
        $from = Time::localToUtc($fromDate . ' 00:00') ?? gmdate('Y-m-d 00:00:00');
        $to = Time::localToUtc($toDate . ' 23:59') ?? gmdate('Y-m-d 23:59:59');
        [$cond, $p] = $actor->scope->sql('a.antenne_id');
        $where = "$cond AND a.starts_at >= ? AND a.starts_at <= ?";
        $p = array_merge($p, [$from, $to]);
        if (!$actor->can('appointments.manage')) {
            $where .= ' AND (a.organizer_id = ? OR EXISTS (SELECT 1 FROM appointment_participants ap WHERE ap.appointment_id = a.id AND ap.user_id = ?))';
            array_push($p, $actor->id, $actor->id);
        }
        $rows = $this->db->all(
            "SELECT a.*, r.name AS room_name, c.matricule FROM appointments a LEFT JOIN rooms r ON r.id = a.room_id LEFT JOIN children c ON c.id = a.child_id
             WHERE $where ORDER BY a.starts_at LIMIT 300",
            $p
        );
        return $rows;
    }

    /** @return array<string,mixed> */
    public function find(Actor $actor, string $uuid): array
    {
        $a = $this->db->one(
            'SELECT a.*, r.name AS room_name, c.matricule, c.uuid AS child_uuid, u.display_name AS organizer FROM appointments a
             JOIN users u ON u.id = a.organizer_id LEFT JOIN rooms r ON r.id = a.room_id LEFT JOIN children c ON c.id = a.child_id WHERE a.uuid = ?',
            [$uuid]
        );
        if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
            throw HttpException::notFound();
        }
        $a['participants'] = $this->db->all('SELECT u.display_name, u.id FROM appointment_participants p JOIN users u ON u.id = p.user_id WHERE p.appointment_id = ? ORDER BY u.display_name', [$a['id']]);
        $isPart = (int) $a['organizer_id'] === $actor->id || in_array($actor->id, array_map('intval', array_column($a['participants'], 'id')), true);
        if (!$isPart && !$actor->can('appointments.manage')) {
            throw HttpException::notFound();
        }
        // La note n'est lisible que par l'organisateur et les participants (pas par la gestion seule).
        $a['note'] = ($isPart && $a['note_enc'] !== null) ? $this->crypto->decrypt($a['note_enc'], self::PURPOSE) : null;
        $a['is_participant'] = $isPart;
        unset($a['note_enc']);
        return $a;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $a = $this->find($actor, $uuid);
        if ((int) $a['organizer_id'] !== $actor->id && !$actor->can('appointments.manage')) {
            throw HttpException::forbidden();
        }
        if (!in_array($a['status'], ['CONFIRME', 'DEMANDE'], true)) {
            throw new ValidationException(['appointment' => 'Ce rendez-vous ne peut plus être annulé.']);
        }
        $this->db->update('appointments', ['status' => 'ANNULE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $a['id']]);
        $this->audit->log('appointment.cancelled', $actor->id, 'appointment', $uuid, null, null, (int) $a['antenne_id'], $request);
    }
}
