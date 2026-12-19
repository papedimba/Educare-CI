<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Time;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Séances et planning. Le non-chevauchement (thérapeute, salle, enfants) est vérifié DANS une transaction,
 * après prise de verrous ordonnés (thérapeute -> salle -> enfants par id croissant) : deux demandes concurrentes
 * sur la même ressource sont sérialisées et la seconde voit la première.
 */
final class TherapyService
{
    public const SPECIALTIES = [
        'ORTHOPHONIE' => 'Orthophonie', 'PSYCHOMOTRICITE' => 'Psychomotricité', 'ERGOTHERAPIE' => 'Ergothérapie',
        'KINESITHERAPIE' => 'Kinésithérapie', 'PSYCHOLOGIE' => 'Psychologie', 'EDUCATION' => 'Éducation spécialisée',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AccessControl $access,
        private readonly ClinicalAccess $clinical,
        private readonly AuditLogger $audit,
        private readonly PlanningGuard $guard,
    ) {
    }

    /** @return list<array<string,mixed>> professionnels planifiables sur cette antenne */
    public function therapists(int $antenneId): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->can((int) $u['id'], 'sessions.schedule') && $this->access->scopeFor((int) $u['id'])->allows($antenneId)) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function rooms(int $antenneId): array
    {
        return $this->db->all('SELECT uuid, name FROM rooms WHERE antenne_id = ? AND is_active = 1 ORDER BY name', [$antenneId]);
    }

    /** Enfants de l'équipe du professionnel dans l'antenne (ADMIS/INSCRIT). @return list<array<string,mixed>> */
    public function teamChildren(int $userId, int $antenneId): array
    {
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.last_name, c.first_name FROM child_care_team t JOIN children c ON c.id = t.child_id
             WHERE t.user_id = ? AND t.valid_to IS NULL AND c.current_antenne_id = ? AND c.status IN ('ADMIS','INSCRIT') ORDER BY c.last_name, c.first_name",
            [$userId, $antenneId]
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function schedule(Actor $actor, array $in, Request $request): string
    {
        $errors = [];
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $therapistUuid = (string) ($in['therapist'] ?? '');
        $therapist = $therapistUuid === ''
            ? $this->db->one('SELECT * FROM users WHERE id = ?', [$actor->id])
            : $this->db->one('SELECT * FROM users WHERE uuid = ?', [$therapistUuid]);
        $self = $therapist !== null && (int) $therapist['id'] === $actor->id;
        if (!$actor->can('sessions.manage') && !($self && $actor->can('sessions.schedule'))) {
            throw HttpException::forbidden();
        }
        if ($therapist === null || $therapist['status'] !== 'ACTIVE' || $therapist['user_type'] !== 'STAFF'
            || !$this->access->scopeFor((int) $therapist['id'])->allows((int) $antenne['id'])) {
            $errors['therapist'] = 'Professionnel invalide pour cette antenne.';
        }
        $specialty = (string) ($in['specialty'] ?? '');
        if (!isset(self::SPECIALTIES[$specialty])) {
            $errors['specialty'] = 'Spécialité invalide.';
        }
        $kind = (string) ($in['kind'] ?? 'INDIVIDUELLE');
        if (!in_array($kind, ['INDIVIDUELLE', 'COLLECTIVE'], true)) {
            $errors['kind'] = 'Type de séance invalide.';
        }
        $start = Time::localToUtc((string) ($in['starts_at'] ?? ''));
        $end = Time::localToUtc((string) ($in['ends_at'] ?? ''));
        if ($start === null || $end === null) {
            $errors['starts_at'] = 'Dates et heures invalides.';
        } elseif ($end <= $start || strtotime($end) - strtotime($start) < 600 || strtotime($end) - strtotime($start) > 4 * 3600) {
            $errors['ends_at'] = 'La séance doit durer entre 10 minutes et 4 heures.';
        }
        $room = null;
        if (($in['room'] ?? '') !== '') {
            $room = $this->db->one('SELECT * FROM rooms WHERE uuid = ? AND is_active = 1', [(string) $in['room']]);
            if ($room === null || (int) $room['antenne_id'] !== (int) $antenne['id']) {
                $errors['room'] = 'Salle invalide pour cette antenne.';
            }
        }
        $childUuids = array_values(array_unique(array_filter((array) ($in['children'] ?? []), 'is_string')));
        if ($childUuids === [] || count($childUuids) > 12 || ($kind === 'INDIVIDUELLE' && count($childUuids) !== 1)) {
            $errors['children'] = $kind === 'INDIVIDUELLE' ? 'Une séance individuelle concerne un seul enfant.' : 'Sélectionnez de 1 à 12 enfants.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $children = [];
        foreach ($childUuids as $cu) {
            $c = $this->db->one('SELECT * FROM children WHERE uuid = ?', [$cu]);
            if ($c === null || (int) $c['current_antenne_id'] !== (int) $antenne['id'] || !$actor->scope->allows((int) $c['current_antenne_id'])
                || !in_array($c['status'], ['ADMIS', 'INSCRIT'], true)) {
                throw new ValidationException(['children' => 'Enfant invalide pour cette antenne.']);
            }
            if (!$this->clinical->isTeamMember((int) $therapist['id'], (int) $c['id'])) {
                throw new ValidationException(['children' => 'Le professionnel doit faire partie de l\'équipe de suivi de chaque enfant.']);
            }
            $children[] = $c;
        }
        usort($children, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $antenne, $therapist, $room, $specialty, $kind, $start, $end, $children, $uuid, $request): void {
            // Verrous dans un ordre global fixe : thérapeute, salle, enfants (id croissant) -> pas d'interblocage.
            $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$therapist['id']]);
            if ($room !== null) {
                $this->db->one('SELECT id FROM rooms WHERE id = ? FOR UPDATE', [$room['id']]);
            }
            foreach ($children as $c) {
                $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$c['id']]);
            }
            $this->guard->assertFree([(int) $therapist['id']], $room === null ? null : (int) $room['id'], array_map(static fn ($c) => (int) $c['id'], $children), $start, $end);
            $now = gmdate('Y-m-d H:i:s');
            $sid = $this->db->insert('therapy_sessions', [
                'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'room_id' => $room['id'] ?? null, 'therapist_id' => $therapist['id'], 'specialty' => $specialty,
                'kind' => $kind, 'starts_at' => $start, 'ends_at' => $end, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($children as $c) {
                $this->db->insert('session_participants', ['session_id' => $sid, 'child_id' => $c['id']]);
            }
            $this->audit->log('session.scheduled', $actor->id, 'therapy_session', $uuid, null, ['therapist' => $therapist['uuid'], 'starts_at' => $start, 'children' => count($children)], (int) $antenne['id'], $request);
        });
        return $uuid;
    }

    /** @return array<string,mixed> séance si l'acteur peut la voir, sinon 404 */
    public function find(Actor $actor, string $uuid): array
    {
        $s = $this->db->one('SELECT s.*, u.display_name AS therapist, r.name AS room_name, a.name AS antenne_name FROM therapy_sessions s JOIN users u ON u.id = s.therapist_id JOIN antennes a ON a.id = s.antenne_id LEFT JOIN rooms r ON r.id = s.room_id WHERE s.uuid = ?', [$uuid]);
        if ($s === null || !$actor->scope->allows((int) $s['antenne_id']) || !$this->canSee($actor, $s)) {
            throw HttpException::notFound();
        }
        $s['participants'] = $this->db->all('SELECT c.uuid, c.matricule, c.last_name, c.first_name, p.attendance FROM session_participants p JOIN children c ON c.id = p.child_id WHERE p.session_id = ? ORDER BY c.last_name', [$s['id']]);
        return $s;
    }

    /** @param array<string,mixed> $s */
    private function canSee(Actor $actor, array $s): bool
    {
        if ($actor->can('sessions.manage') || ((int) $s['therapist_id'] === $actor->id)) {
            return $actor->can('sessions.view') || $actor->can('sessions.manage') || $actor->can('sessions.schedule');
        }
        if (!$actor->can('sessions.view')) {
            return false;
        }
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM session_participants p JOIN child_care_team t ON t.child_id = p.child_id AND t.user_id = ? AND t.valid_to IS NULL WHERE p.session_id = ?',
            [$actor->id, $s['id']]
        ) > 0;
    }

    /** @return list<array<string,mixed>> séances visibles entre deux dates locales (Y-m-d) */
    public function listBetween(Actor $actor, string $fromDate, string $toDate): array
    {
        $from = Time::localToUtc($fromDate . ' 00:00') ?? gmdate('Y-m-d 00:00:00');
        $to = Time::localToUtc($toDate . ' 23:59') ?? gmdate('Y-m-d 23:59:59');
        [$cond, $p] = $actor->scope->sql('s.antenne_id');
        $where = "$cond AND s.starts_at >= ? AND s.starts_at <= ?";
        $params = array_merge($p, [$from, $to]);
        if (!$actor->can('sessions.manage')) {
            $where .= ' AND (s.therapist_id = ? OR EXISTS (SELECT 1 FROM session_participants sp JOIN child_care_team t ON t.child_id = sp.child_id AND t.user_id = ? AND t.valid_to IS NULL WHERE sp.session_id = s.id))';
            array_push($params, $actor->id, $actor->id);
        }
        $rows = $this->db->all(
            "SELECT s.*, u.display_name AS therapist, r.name AS room_name FROM therapy_sessions s JOIN users u ON u.id = s.therapist_id LEFT JOIN rooms r ON r.id = s.room_id
             WHERE $where ORDER BY s.starts_at LIMIT 300",
            $params
        );
        foreach ($rows as &$s) {
            $s['participants'] = $this->db->all('SELECT c.last_name, c.first_name FROM session_participants p JOIN children c ON c.id = p.child_id WHERE p.session_id = ? ORDER BY c.last_name', [$s['id']]);
        }
        return $rows;
    }

    private function mayAct(Actor $actor, array $s): void
    {
        if (!$actor->can('sessions.manage') && (int) $s['therapist_id'] !== $actor->id) {
            throw HttpException::forbidden();
        }
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $s = $this->find($actor, $uuid);
            $this->mayAct($actor, $s);
            if ($s['status'] !== 'PLANIFIEE') {
                throw new ValidationException(['session' => 'Seule une séance planifiée peut être annulée.']);
            }
            $this->db->update('therapy_sessions', ['status' => 'ANNULEE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $s['id']]);
            $this->audit->log('session.cancelled', $actor->id, 'therapy_session', $uuid, null, null, (int) $s['antenne_id'], $request);
        });
    }

    /** @param array<string,string> $attendance childUuid => PRESENT|ABSENT|EXCUSE */
    public function complete(Actor $actor, string $uuid, array $attendance, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $uuid, $attendance, $request): void {
            $s = $this->find($actor, $uuid);
            $this->mayAct($actor, $s);
            if ($s['status'] !== 'PLANIFIEE') {
                throw new ValidationException(['session' => 'Cette séance n\'est plus planifiée.']);
            }
            if ($s['starts_at'] > gmdate('Y-m-d H:i:s')) {
                throw new ValidationException(['session' => 'La séance n\'a pas encore commencé.']);
            }
            foreach ($s['participants'] as $p) {
                $a = $attendance[$p['uuid']] ?? '';
                if (!in_array($a, ['PRESENT', 'ABSENT', 'EXCUSE'], true)) {
                    throw new ValidationException(['attendance' => 'Renseignez la présence de chaque enfant.']);
                }
                $this->db->execute('UPDATE session_participants sp JOIN children c ON c.id = sp.child_id SET sp.attendance = ? WHERE sp.session_id = ? AND c.uuid = ?', [$a, $s['id'], $p['uuid']]);
            }
            $this->db->update('therapy_sessions', ['status' => 'REALISEE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $s['id']]);
            $this->audit->log('session.completed', $actor->id, 'therapy_session', $uuid, null, null, (int) $s['antenne_id'], $request);
        });
    }

    /** Remplace le thérapeute d'une séance planifiée (le remplaçant doit être dans l'équipe de chaque enfant). */
    public function replace(Actor $actor, string $uuid, string $newTherapistUuid, string $reason, Request $request): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif obligatoire (255 caractères max).']);
        }
        $this->db->transaction(function () use ($actor, $uuid, $newTherapistUuid, $reason, $request): void {
            $row = $this->db->one('SELECT * FROM therapy_sessions WHERE uuid = ?', [$uuid]);
            if ($row === null || !$actor->scope->allows((int) $row['antenne_id'])) {
                throw HttpException::notFound();
            }
            if (!$actor->can('leaves.manage') && !$actor->can('sessions.manage')) {
                throw HttpException::forbidden();
            }
            $new = $this->db->one("SELECT * FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$newTherapistUuid]);
            if ($new === null || !$this->access->can((int) $new['id'], 'sessions.schedule') || !$this->access->scopeFor((int) $new['id'])->allows((int) $row['antenne_id'])) {
                throw new ValidationException(['therapist' => 'Remplaçant invalide pour cette antenne.']);
            }
            // verrous ordonnés : anciens/nouveaux utilisateurs par id croissant, salle, enfants
            $ids = [(int) $row['therapist_id'], (int) $new['id']];
            sort($ids);
            foreach (array_unique($ids) as $id) {
                $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$id]);
            }
            $row = $this->db->one('SELECT * FROM therapy_sessions WHERE id = ? FOR UPDATE', [$row['id']]);
            if ($row['status'] !== 'PLANIFIEE' || $row['starts_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new ValidationException(['session' => 'Seule une séance planifiée et à venir peut être remplacée.']);
            }
            if ((int) $new['id'] === (int) $row['therapist_id']) {
                throw new ValidationException(['therapist' => 'Le remplaçant doit être une autre personne.']);
            }
            $childIds = array_map('intval', array_column($this->db->all('SELECT child_id FROM session_participants WHERE session_id = ? ORDER BY child_id', [$row['id']]), 'child_id'));
            foreach ($childIds as $cid) {
                if (!$this->clinical->isTeamMember((int) $new['id'], $cid)) {
                    throw new ValidationException(['therapist' => 'Le remplaçant doit faire partie de l\'équipe de suivi de chaque enfant.']);
                }
            }
            $this->guard->assertFree([(int) $new['id']], null, [], $row['starts_at'], $row['ends_at'], ['session' => (int) $row['id']]);
            $this->db->update('therapy_sessions', ['therapist_id' => $new['id'], 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $row['id']]);
            $this->db->insert('session_replacements', [
                'session_id' => $row['id'], 'original_user_id' => $row['therapist_id'], 'replacement_user_id' => $new['id'],
                'reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->audit->log('session.replaced', $actor->id, 'therapy_session', $uuid, ['therapist_id' => (int) $row['therapist_id']], ['therapist_id' => (int) $new['id']], (int) $row['antenne_id'], $request);
        });
    }
}
