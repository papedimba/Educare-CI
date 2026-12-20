<?php
declare(strict_types=1);

namespace App\Services\Support;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\Portal\NotificationService;

/**
 * Soutien scolaire : ateliers, membres, séances, présences, objectifs individuels.
 * Moindre privilège : sans `support.manage`, on ne voit et ne touche que les ateliers où l'on intervient. Les objectifs ne sont visibles des parents qu'après un partage motivé.
 */
final class SupportService
{
    public const ATTENDANCE = ['PRESENT' => 'Présent', 'ABSENT' => 'Absent', 'EXCUSE' => 'Excusé', 'RETARD' => 'En retard'];
    public const OBJECTIVES = ['A_TRAVAILLER' => 'À travailler', 'EN_COURS' => 'En cours', 'ACQUIS' => 'Acquis'];
    private const PURPOSE = 'support';

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {
    }

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    // ---------- ateliers ----------

    /** @return list<array<string,mixed>> */
    public function groups(Actor $actor): array
    {
        $this->need($actor, 'support.view');
        [$cond, $p] = $actor->scope->sql('g.antenne_id');
        $sql = "SELECT g.uuid, g.name, g.subject, g.capacity, g.status, y.label AS year_label, a.name AS antenne_name,
                       (SELECT COUNT(*) FROM support_members m WHERE m.group_id = g.id AND m.status = 'ACTIF') AS members
                FROM support_groups g JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE $cond";
        if (!$actor->can('support.manage')) {
            $sql .= ' AND EXISTS (SELECT 1 FROM support_group_staff s WHERE s.group_id = g.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY y.start_date DESC, a.name, g.name LIMIT 300', $p);
    }

    /** @return list<array<string,mixed>> années scolaires récentes */
    public function years(): array
    {
        return $this->db->all('SELECT uuid, label, is_current FROM school_years ORDER BY start_date DESC LIMIT 10');
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function createGroup(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'support.manage');
        $antenne = $this->db->one('SELECT id, uuid FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $year = $this->db->one('SELECT id FROM school_years WHERE uuid = ?', [(string) ($in['school_year'] ?? '')]);
        $name = trim((string) ($in['name'] ?? ''));
        $subject = trim((string) ($in['subject'] ?? ''));
        $cap = filter_var($in['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]);
        $e = [];
        if ($year === null) {
            $e['school_year'] = 'Année scolaire inconnue.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $e['name'] = 'Nom de 2 à 120 caractères.';
        }
        if (mb_strlen($subject) < 2 || mb_strlen($subject) > 80) {
            $e['subject'] = 'Matière de 2 à 80 caractères.';
        }
        if ($cap === false) {
            $e['capacity'] = 'Capacité de 1 à 60.';
        }
        if ($e === [] && $this->db->one('SELECT id FROM support_groups WHERE antenne_id = ? AND school_year_id = ? AND name = ?', [$antenne['id'], $year['id'], $name]) !== null) {
            $e['name'] = 'Un atelier porte déjà ce nom pour cette année.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('support_groups', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'school_year_id' => $year['id'], 'name' => $name, 'subject' => $subject, 'capacity' => $cap, 'status' => 'ACTIF', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('support.group_created', $actor->id, 'support_group', $uuid, null, ['name' => $name], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** Atelier visible de l'acteur (périmètre + intervenant ou gestionnaire), sinon 404. @return array<string,mixed> */
    public function group(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'support.view');
        $g = $this->db->one('SELECT g.*, y.label AS year_label, a.name AS antenne_name FROM support_groups g JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE g.uuid = ?', [$uuid]);
        if ($g === null || !$actor->scope->allows((int) $g['antenne_id']) || !$this->mayAccess($actor, (int) $g['id'])) {
            throw HttpException::notFound();
        }
        return $g;
    }

    private function mayAccess(Actor $actor, int $groupId): bool
    {
        return $actor->can('support.manage') || $this->db->one('SELECT 1 AS x FROM support_group_staff WHERE group_id = ? AND user_id = ?', [$groupId, $actor->id]) !== null;
    }

    /** Écriture « intervenant » : support.teach + accès à l'atelier, atelier non clos. @return array<string,mixed> */
    private function teachable(Actor $actor, string $groupUuid): array
    {
        $this->need($actor, 'support.teach');
        $g = $this->group($actor, $groupUuid);
        if ($g['status'] !== 'ACTIF') {
            throw new ValidationException(['group' => 'Atelier clos.']);
        }
        return $g;
    }

    public function closeGroup(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'support.manage');
        $g = $this->group($actor, $uuid);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($g, $now): void {
            $this->db->update('support_groups', ['status' => 'CLOS', 'updated_at' => $now], ['id' => $g['id']]);
            $this->db->execute("UPDATE support_members SET status = 'SORTI', active_key = NULL, end_date = ? WHERE group_id = ? AND status = 'ACTIF'", [gmdate('Y-m-d'), $g['id']]);
        });
        $this->audit->log('support.group_closed', $actor->id, 'support_group', $uuid, null, null, (int) $g['antenne_id'], $request);
    }

    // ---------- intervenants ----------

    /** @return list<array<string,mixed>> */
    public function staff(array $group): array
    {
        return $this->db->all('SELECT u.uuid, u.display_name FROM support_group_staff s JOIN users u ON u.id = s.user_id WHERE s.group_id = ? ORDER BY u.display_name', [$group['id']]);
    }

    /** Intervenants possibles : personnel actif habilité `support.teach`, rattaché à l'antenne. @return list<array<string,mixed>> */
    public function staffCandidates(array $group): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows((int) $group['antenne_id']) && $this->access->can((int) $u['id'], 'support.teach')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    public function assignStaff(Actor $actor, string $groupUuid, string $userUuid, Request $request): void
    {
        $this->need($actor, 'support.manage');
        $g = $this->group($actor, $groupUuid);
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$userUuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $g['antenne_id']) || !$this->access->can((int) $u['id'], 'support.teach')) {
            throw new ValidationException(['user' => 'Intervenant invalide pour cette antenne.']);
        }
        $this->db->execute('INSERT IGNORE INTO support_group_staff (group_id, user_id) VALUES (?, ?)', [$g['id'], $u['id']]);
        $this->audit->log('support.staff_assigned', $actor->id, 'support_group', $groupUuid, null, null, (int) $g['antenne_id'], $request);
    }

    // ---------- membres ----------

    /** @return list<array<string,mixed>> */
    public function members(array $group): array
    {
        return $this->db->all(
            "SELECT m.uuid, m.start_date, c.uuid AS child_uuid, c.matricule, c.first_name, c.last_name FROM support_members m JOIN children c ON c.id = m.child_id
             WHERE m.group_id = ? AND m.status = 'ACTIF' ORDER BY c.last_name, c.first_name",
            [$group['id']]
        );
    }

    /** Enfants inscrits de l'antenne, hors membres actifs. @return list<array<string,mixed>> */
    public function childCandidates(array $group): array
    {
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM children c WHERE c.current_antenne_id = ? AND c.status = 'INSCRIT'
             AND NOT EXISTS (SELECT 1 FROM support_members m WHERE m.group_id = ? AND m.child_id = c.id AND m.status = 'ACTIF') ORDER BY c.last_name, c.first_name LIMIT 300",
            [$group['antenne_id'], $group['id']]
        );
    }

    public function addMember(Actor $actor, string $groupUuid, string $childUuid, Request $request): void
    {
        $this->need($actor, 'support.manage');
        $this->db->transaction(function () use ($actor, $groupUuid, $childUuid, $request): void {
            $g = $this->group($actor, $groupUuid);
            $g = $this->db->one('SELECT * FROM support_groups WHERE id = ? FOR UPDATE', [$g['id']]);
            if ($g['status'] !== 'ACTIF') {
                throw new ValidationException(['group' => 'Atelier clos.']);
            }
            $c = $this->db->one("SELECT id, current_antenne_id, status FROM children WHERE uuid = ?", [$childUuid]);
            if ($c === null || (int) $c['current_antenne_id'] !== (int) $g['antenne_id'] || $c['status'] !== 'INSCRIT') {
                throw new ValidationException(['child' => 'Enfant inscrit de cette antenne requis.']);
            }
            if ($this->db->one("SELECT id FROM support_members WHERE group_id = ? AND child_id = ? AND status = 'ACTIF'", [$g['id'], $c['id']]) !== null) {
                throw new ValidationException(['child' => 'Cet enfant est déjà dans l\'atelier.']);
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM support_members WHERE group_id = ? AND status = 'ACTIF'", [$g['id']]) >= (int) $g['capacity']) {
                throw new ValidationException(['child' => 'Capacité de l\'atelier atteinte.']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('support_members', ['uuid' => $uuid, 'group_id' => $g['id'], 'child_id' => $c['id'], 'antenne_id' => $g['antenne_id'], 'status' => 'ACTIF', 'active_key' => 1, 'start_date' => gmdate('Y-m-d'), 'added_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('support.member_added', $actor->id, 'support_member', $uuid, null, null, (int) $g['antenne_id'], $request);
        });
    }

    public function endMember(Actor $actor, string $memberUuid, Request $request): string
    {
        $this->need($actor, 'support.manage');
        $m = $this->db->one("SELECT m.*, g.uuid AS group_uuid FROM support_members m JOIN support_groups g ON g.id = m.group_id WHERE m.uuid = ?", [$memberUuid]);
        if ($m === null || !$actor->scope->allows((int) $m['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ($m['status'] !== 'ACTIF') {
            throw new ValidationException(['member' => 'Déjà sorti.']);
        }
        $this->db->update('support_members', ['status' => 'SORTI', 'active_key' => null, 'end_date' => gmdate('Y-m-d')], ['id' => $m['id']]);
        $this->audit->log('support.member_ended', $actor->id, 'support_member', $memberUuid, null, null, (int) $m['antenne_id'], $request);
        return (string) $m['group_uuid'];
    }

    // ---------- séances et présences ----------

    /** @return list<array<string,mixed>> */
    public function sessions(array $group): array
    {
        return $this->db->all('SELECT s.uuid, s.session_date, s.start_time, s.end_time, s.topic, s.status, (SELECT COUNT(*) FROM support_attendance a WHERE a.session_id = s.id) AS recorded FROM support_sessions s WHERE s.group_id = ? ORDER BY s.session_date DESC, s.start_time DESC LIMIT 100', [$group['id']]);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function addSession(Actor $actor, string $groupUuid, array $in, Request $request): string
    {
        $g = $this->teachable($actor, $groupUuid);
        $date = (string) ($in['session_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $topic = trim((string) ($in['topic'] ?? ''));
        $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $e = [];
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d', strtotime('-30 days')) || $date > gmdate('Y-m-d', strtotime('+365 days'))) {
            $e['session_date'] = 'Date invalide (de -30 jours à +1 an).';
        }
        if (!preg_match($hm, $start) || !preg_match($hm, $end) || $end <= $start) {
            $e['start_time'] = 'Horaires invalides (HH:MM, fin après début).';
        }
        if (mb_strlen($topic) > 150) {
            $e['topic'] = '150 caractères maximum. Aucun nom d\'enfant ici.';
        }
        if ($e === [] && $this->db->one("SELECT id FROM support_sessions WHERE group_id = ? AND session_date = ? AND status = 'PLANIFIEE' AND start_time < ? AND end_time > ?", [$g['id'], $date, $end . ':00', $start . ':00']) !== null) {
            $e['start_time'] = 'Une autre séance de cet atelier chevauche ce créneau.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('support_sessions', ['uuid' => $uuid, 'group_id' => $g['id'], 'antenne_id' => $g['antenne_id'], 'session_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'topic' => $topic === '' ? null : $topic, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('support.session_added', $actor->id, 'support_session', $uuid, null, ['date' => $date], (int) $g['antenne_id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function session(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'support.view');
        $s = $this->db->one('SELECT s.*, g.uuid AS group_uuid, g.name AS group_name, g.status AS group_status FROM support_sessions s JOIN support_groups g ON g.id = s.group_id WHERE s.uuid = ?', [$uuid]);
        if ($s === null || !$actor->scope->allows((int) $s['antenne_id']) || !$this->mayAccess($actor, (int) $s['group_id'])) {
            throw HttpException::notFound();
        }
        return $s;
    }

    /** @return list<array<string,mixed>> */
    public function sheet(array $session): array
    {
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.first_name, c.last_name, a.status AS attendance FROM support_members m JOIN children c ON c.id = m.child_id
             LEFT JOIN support_attendance a ON a.session_id = ? AND a.child_id = c.id WHERE m.group_id = ? AND m.status = 'ACTIF' ORDER BY c.last_name, c.first_name",
            [$session['id'], $session['group_id']]
        );
    }

    /** @param array<string,mixed> $statuses uuid d'enfant => statut */
    public function record(Actor $actor, string $uuid, array $statuses, Request $request): int
    {
        $s = $this->session($actor, $uuid);
        $this->teachable($actor, $s['group_uuid']);
        if ($s['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['session' => 'Séance annulée.']);
        }
        if ($s['session_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['session' => 'On ne fait pas l\'appel d\'une séance à venir.']);
        }
        $n = 0;
        $this->db->transaction(function () use ($actor, $s, $statuses, &$n): void {
            foreach ($statuses as $cu => $st) {
                if ($st === '' || $st === null) {
                    continue;
                }
                if (!isset(self::ATTENDANCE[(string) $st])) {
                    throw new ValidationException(['status' => 'Statut invalide.']);
                }
                $c = $this->db->one("SELECT c.id FROM children c JOIN support_members m ON m.child_id = c.id AND m.group_id = ? AND m.status = 'ACTIF' WHERE c.uuid = ?", [$s['group_id'], (string) $cu]);
                if ($c === null) {
                    throw new ValidationException(['status' => 'Enfant hors de l\'atelier.']);
                }
                $this->db->execute('INSERT INTO support_attendance (session_id, child_id, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)', [$s['id'], $c['id'], (string) $st, $actor->id, gmdate('Y-m-d H:i:s')]);
                $n++;
            }
        });
        $this->audit->log('support.attendance_recorded', $actor->id, 'support_session', $uuid, null, ['count' => $n], (int) $s['antenne_id'], $request);
        return $n;
    }

    public function cancelSession(Actor $actor, string $uuid, Request $request): string
    {
        $s = $this->session($actor, $uuid);
        $this->teachable($actor, $s['group_uuid']);
        if ((int) $this->db->value('SELECT COUNT(*) FROM support_attendance WHERE session_id = ?', [$s['id']]) > 0) {
            throw new ValidationException(['session' => 'Une séance dont l\'appel est fait ne s\'annule pas.']);
        }
        $this->db->update('support_sessions', ['status' => 'ANNULEE'], ['id' => $s['id']]);
        $this->audit->log('support.session_cancelled', $actor->id, 'support_session', $uuid, null, null, (int) $s['antenne_id'], $request);
        return (string) $s['group_uuid'];
    }

    // ---------- objectifs ----------

    /** @return list<array<string,mixed>> objectifs de l'atelier avec le texte déchiffré */
    public function objectives(array $group): array
    {
        $rows = $this->db->all(
            'SELECT o.uuid, o.status, o.parent_visible, o.share_reason, o.text_enc, c.uuid AS child_uuid, c.first_name, c.last_name FROM support_objectives o JOIN children c ON c.id = o.child_id WHERE o.group_id = ? ORDER BY c.last_name, c.first_name, o.id',
            [$group['id']]
        );
        foreach ($rows as &$r) {
            $r['text'] = $this->crypto->decrypt((string) $r['text_enc'], self::PURPOSE);
            unset($r['text_enc']);
        }
        return $rows;
    }

    public function addObjective(Actor $actor, string $groupUuid, string $childUuid, string $text, Request $request): void
    {
        $g = $this->teachable($actor, $groupUuid);
        $text = trim($text);
        if (mb_strlen($text) < 3 || mb_strlen($text) > 300) {
            throw new ValidationException(['text' => 'Objectif de 3 à 300 caractères (faits pédagogiques, aucun diagnostic).']);
        }
        $c = $this->db->one("SELECT c.id FROM children c JOIN support_members m ON m.child_id = c.id AND m.group_id = ? AND m.status = 'ACTIF' WHERE c.uuid = ?", [$g['id'], $childUuid]);
        if ($c === null) {
            throw new ValidationException(['child' => 'Enfant hors de l\'atelier.']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('support_objectives', ['uuid' => $uuid, 'group_id' => $g['id'], 'child_id' => $c['id'], 'antenne_id' => $g['antenne_id'], 'text_enc' => $this->crypto->encrypt($text, self::PURPOSE), 'status' => 'A_TRAVAILLER', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('support.objective_added', $actor->id, 'support_objective', $uuid, null, null, (int) $g['antenne_id'], $request);
    }

    /** @return array<string,mixed> */
    private function objective(Actor $actor, string $uuid): array
    {
        $o = $this->db->one('SELECT o.*, g.uuid AS group_uuid, c.uuid AS child_uuid FROM support_objectives o JOIN support_groups g ON g.id = o.group_id JOIN children c ON c.id = o.child_id WHERE o.uuid = ?', [$uuid]);
        if ($o === null || !$actor->scope->allows((int) $o['antenne_id']) || !$this->mayAccess($actor, (int) $o['group_id'])) {
            throw HttpException::notFound();
        }
        return $o;
    }

    public function setObjectiveStatus(Actor $actor, string $uuid, string $status, Request $request): string
    {
        $this->need($actor, 'support.teach');
        $o = $this->objective($actor, $uuid);
        if (!isset(self::OBJECTIVES[$status])) {
            throw new ValidationException(['status' => 'Statut invalide.']);
        }
        $this->db->update('support_objectives', ['status' => $status, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $o['id']]);
        $this->audit->log('support.objective_status', $actor->id, 'support_objective', $uuid, ['status' => $o['status']], ['status' => $status], (int) $o['antenne_id'], $request);
        return (string) $o['group_uuid'];
    }

    /** Partage (ou retrait) aux parents : acte explicite, motivé, journalisé. */
    public function shareObjective(Actor $actor, string $uuid, bool $share, string $reason, Request $request): string
    {
        $this->need($actor, 'support.share');
        $o = $this->objective($actor, $uuid);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('support_objectives', $share ? ['parent_visible' => 1, 'share_reason' => $reason, 'shared_by' => $actor->id, 'shared_at' => $now, 'updated_at' => $now] : ['parent_visible' => 0, 'share_reason' => null, 'shared_by' => null, 'shared_at' => null, 'updated_at' => $now], ['id' => $o['id']]);
        $this->audit->log($share ? 'support.objective_shared' : 'support.objective_unshared', $actor->id, 'support_objective', $uuid, null, ['reason' => $reason], (int) $o['antenne_id'], $request);
        if ($share) {
            $this->notifications->notifyGuardiansOfChild((int) $o['child_id'], 'Soutien scolaire', 'Une information de soutien scolaire est disponible dans votre espace parent.', '/portal/children/' . $o['child_uuid'] . '/support', 'portal.support.view');
        }
        return (string) $o['group_uuid'];
    }
}
