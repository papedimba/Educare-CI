<?php
declare(strict_types=1);

namespace App\Services\Coaching;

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
 * Accompagnement des familles : un dossier ouvert par enfant, un coach responsable, des notes chiffrées.
 * Moindre privilège : sans `coaching.manage`, on ne voit que ses propres accompagnements. Une note n'est visible des parents qu'après un partage motivé.
 */
final class CoachingService
{
    public const KINDS = ['ENTRETIEN' => 'Entretien', 'APPEL' => 'Appel', 'VISITE' => 'Visite à domicile', 'AUTRE' => 'Autre'];
    private const PURPOSE = 'coaching';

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

    /** @return list<array<string,mixed>> */
    public function cases(Actor $actor): array
    {
        $this->need($actor, 'coaching.view');
        [$cond, $p] = $actor->scope->sql('k.antenne_id');
        $sql = "SELECT k.uuid, k.status, k.opened_on, k.closed_on, c.matricule, c.first_name, c.last_name, u.display_name AS coach_name
                FROM coaching_cases k JOIN children c ON c.id = k.child_id JOIN users u ON u.id = k.coach_id WHERE $cond";
        if (!$actor->can('coaching.manage')) {
            $sql .= ' AND k.coach_id = ?';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY k.status, k.opened_on DESC LIMIT 300', $p);
    }

    /** @return list<array<string,mixed>> enfants inscrits sans accompagnement ouvert (périmètre) */
    public function childCandidates(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        return $this->db->all("SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM children c WHERE $cond AND c.status = 'INSCRIT' AND NOT EXISTS (SELECT 1 FROM coaching_cases k WHERE k.child_id = c.id AND k.status = 'OUVERT') ORDER BY c.last_name, c.first_name LIMIT 300", $p);
    }

    /** @return list<array<string,mixed>> coachs possibles pour une antenne */
    public function coachCandidates(int $antenneId): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows($antenneId) && $this->access->can((int) $u['id'], 'coaching.coach')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    private function coach(string $uuid, int $antenneId): array
    {
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$uuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows($antenneId) || !$this->access->can((int) $u['id'], 'coaching.coach')) {
            throw new ValidationException(['coach' => 'Coach invalide pour cette antenne.']);
        }
        return $u;
    }

    public function open(Actor $actor, string $childUuid, string $coachUuid, string $goal, Request $request): string
    {
        $this->need($actor, 'coaching.manage');
        $c = $this->db->one("SELECT id, uuid, current_antenne_id, status FROM children WHERE uuid = ?", [$childUuid]);
        if ($c === null || $c['status'] !== 'INSCRIT' || !$actor->scope->allows((int) $c['current_antenne_id'])) {
            throw new ValidationException(['child' => 'Enfant inscrit de votre périmètre requis.']);
        }
        $coach = $this->coach($coachUuid, (int) $c['current_antenne_id']);
        $goal = trim($goal);
        if (mb_strlen($goal) < 3 || mb_strlen($goal) > 500) {
            throw new ValidationException(['goal' => 'Objectif de 3 à 500 caractères (faits et besoins de la famille, aucun diagnostic).']);
        }
        if ($this->db->one("SELECT id FROM coaching_cases WHERE child_id = ? AND status = 'OUVERT'", [$c['id']]) !== null) {
            throw new ValidationException(['child' => 'Un accompagnement est déjà ouvert pour cet enfant.']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('coaching_cases', ['uuid' => $uuid, 'antenne_id' => $c['current_antenne_id'], 'child_id' => $c['id'], 'coach_id' => $coach['id'], 'goal_enc' => $this->crypto->encrypt($goal, self::PURPOSE), 'status' => 'OUVERT', 'active_key' => 1, 'opened_on' => gmdate('Y-m-d'), 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('coaching.case_opened', $actor->id, 'coaching_case', $uuid, null, null, (int) $c['current_antenne_id'], $request);
        $this->notifications->notifyUser((int) $coach['id'], 'Coaching parental', 'Un accompagnement de famille vous a été confié.', '/coaching/cases/' . $uuid);
        return $uuid;
    }

    /** Dossier visible (périmètre + coach ou gestionnaire), sinon 404 ; la consultation est journalisée. @return array<string,mixed> */
    public function case(Actor $actor, string $uuid, bool $log = false, ?Request $request = null): array
    {
        $this->need($actor, 'coaching.view');
        $k = $this->db->one('SELECT k.*, c.uuid AS child_uuid, c.matricule, c.first_name, c.last_name, u.display_name AS coach_name, a.name AS antenne_name FROM coaching_cases k JOIN children c ON c.id = k.child_id JOIN users u ON u.id = k.coach_id JOIN antennes a ON a.id = k.antenne_id WHERE k.uuid = ?', [$uuid]);
        if ($k === null || !$actor->scope->allows((int) $k['antenne_id']) || !($actor->can('coaching.manage') || (int) $k['coach_id'] === $actor->id)) {
            throw HttpException::notFound();
        }
        if ($log) {
            $this->db->insert('access_logs', ['user_id' => $actor->id, 'child_id' => $k['child_id'], 'resource' => 'coaching.case', 'purpose' => null, 'ip' => $request?->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        }
        $k['goal'] = $this->crypto->decrypt((string) $k['goal_enc'], self::PURPOSE);
        unset($k['goal_enc']);
        return $k;
    }

    /** @return list<array<string,mixed>> notes avec le texte déchiffré */
    public function notes(array $case): array
    {
        $rows = $this->db->all('SELECT n.uuid, n.note_date, n.kind, n.content_enc, n.parent_visible, n.share_reason, u.display_name AS author FROM coaching_notes n JOIN users u ON u.id = n.created_by WHERE n.case_id = ? ORDER BY n.note_date DESC, n.id DESC LIMIT 200', [$case['id']]);
        foreach ($rows as &$r) {
            $r['content'] = $this->crypto->decrypt((string) $r['content_enc'], self::PURPOSE);
            unset($r['content_enc']);
        }
        return $rows;
    }

    public function addNote(Actor $actor, string $caseUuid, string $date, string $kind, string $content, Request $request): void
    {
        $this->need($actor, 'coaching.coach');
        $k = $this->case($actor, $caseUuid);
        if ((int) $k['coach_id'] !== $actor->id) {
            throw HttpException::forbidden(); // seul le coach responsable écrit
        }
        if ($k['status'] !== 'OUVERT') {
            throw new ValidationException(['case' => 'Accompagnement clos.']);
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $content = trim($content);
        $e = [];
        if ($d === false || $d->format('Y-m-d') !== $date || $date > gmdate('Y-m-d') || $date < $k['opened_on']) {
            $e['note_date'] = 'Date invalide (depuis l\'ouverture jusqu\'à aujourd\'hui).';
        }
        if (!isset(self::KINDS[$kind])) {
            $e['kind'] = 'Type invalide.';
        }
        if (mb_strlen($content) < 3 || mb_strlen($content) > 3000) {
            $e['content'] = 'Note de 3 à 3000 caractères (faits, aucun diagnostic).';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('coaching_notes', ['uuid' => $uuid, 'case_id' => $k['id'], 'antenne_id' => $k['antenne_id'], 'note_date' => $date, 'kind' => $kind, 'content_enc' => $this->crypto->encrypt($content, self::PURPOSE), 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('coaching.note_added', $actor->id, 'coaching_note', $uuid, null, null, (int) $k['antenne_id'], $request);
    }

    public function reassign(Actor $actor, string $caseUuid, string $coachUuid, Request $request): void
    {
        $this->need($actor, 'coaching.manage');
        $k = $this->case($actor, $caseUuid);
        if ($k['status'] !== 'OUVERT') {
            throw new ValidationException(['case' => 'Accompagnement clos.']);
        }
        $coach = $this->coach($coachUuid, (int) $k['antenne_id']);
        $this->db->update('coaching_cases', ['coach_id' => $coach['id'], 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $k['id']]);
        $this->audit->log('coaching.coach_changed', $actor->id, 'coaching_case', $caseUuid, ['coach' => $k['coach_id']], ['coach' => $coach['id']], (int) $k['antenne_id'], $request);
        $this->notifications->notifyUser((int) $coach['id'], 'Coaching parental', 'Un accompagnement de famille vous a été confié.', '/coaching/cases/' . $caseUuid);
    }

    public function close(Actor $actor, string $caseUuid, Request $request): void
    {
        $this->need($actor, 'coaching.view');
        $k = $this->case($actor, $caseUuid);
        if (!$actor->can('coaching.manage') && (int) $k['coach_id'] !== $actor->id) {
            throw HttpException::forbidden();
        }
        if ($k['status'] !== 'OUVERT') {
            throw new ValidationException(['case' => 'Déjà clos.']);
        }
        $this->db->update('coaching_cases', ['status' => 'CLOS', 'active_key' => null, 'closed_on' => gmdate('Y-m-d'), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $k['id']]);
        $this->audit->log('coaching.case_closed', $actor->id, 'coaching_case', $caseUuid, null, null, (int) $k['antenne_id'], $request);
    }

    /** Partage (ou retrait) d'une note aux parents de l'enfant : acte explicite, motivé, journalisé. */
    public function shareNote(Actor $actor, string $noteUuid, bool $share, string $reason, Request $request): string
    {
        $this->need($actor, 'coaching.share');
        $n = $this->db->one('SELECT n.id, n.case_id, k.uuid AS case_uuid, k.child_id, k.antenne_id, c.uuid AS child_uuid FROM coaching_notes n JOIN coaching_cases k ON k.id = n.case_id JOIN children c ON c.id = k.child_id WHERE n.uuid = ?', [$noteUuid]);
        if ($n === null || !$actor->scope->allows((int) $n['antenne_id'])) {
            throw HttpException::notFound();
        }
        $this->case($actor, (string) $n['case_uuid']); // appartenance : gestionnaire ou coach
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('coaching_notes', $share ? ['parent_visible' => 1, 'share_reason' => $reason, 'shared_by' => $actor->id, 'shared_at' => $now] : ['parent_visible' => 0, 'share_reason' => null, 'shared_by' => null, 'shared_at' => null], ['id' => $n['id']]);
        $this->audit->log($share ? 'coaching.note_shared' : 'coaching.note_unshared', $actor->id, 'coaching_note', $noteUuid, null, ['reason' => $reason], (int) $n['antenne_id'], $request);
        if ($share) {
            $this->notifications->notifyGuardiansOfChild((int) $n['child_id'], 'Coaching parental', 'Un compte rendu d\'accompagnement est disponible dans votre espace parent.', '/portal/children/' . $n['child_uuid'] . '/coaching', 'portal.coaching.view');
        }
        return (string) $n['case_uuid'];
    }
}
