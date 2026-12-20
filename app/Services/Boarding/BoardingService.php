<?php
declare(strict_types=1);

namespace App\Services\Boarding;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\ClinicalAccess;
use App\Services\Portal\NotificationService;

/**
 * Internat : admissions, suivi quotidien (entrées immuables, chiffrées), appel du soir.
 * Règles : périmètre d'antenne + permission à chaque appel ; la santé exige `boarding.health` et chaque lecture est journalisée ;
 * rien n'est visible des parents sans acte explicite (à la saisie pour repas/sommeil/activité, sinon partage motivé).
 */
final class BoardingService
{
    public const PURPOSE = 'boarding';
    public const KINDS = ['REPAS' => 'Repas', 'SOMMEIL' => 'Sommeil', 'ACTIVITE' => 'Activité', 'TRANSMISSION' => 'Transmission entre équipes', 'INCIDENT' => 'Incident', 'SANTE' => 'Santé'];
    public const NIGHTS = ['PRESENT' => 'Présent', 'ABSENT' => 'Absent', 'PERMISSION' => 'En permission'];
    /** Peuvent être partagés par leur auteur dès la saisie (suivi courant). */
    private const PARENT_AT_CREATION = ['REPAS', 'SOMMEIL', 'ACTIVITE'];
    private const BACKDATE_DAYS = 7;

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly ChildRepository $children,
        private readonly AuditLogger $audit,
        private readonly ClinicalAccess $access,
        private readonly NotificationService $notifications,
    ) {
    }

    // ---------- admissions ----------

    /** @return list<array<string,mixed>> */
    public function admissions(Actor $actor, string $status = 'ACTIVE'): array
    {
        [$cond, $p] = $actor->scope->sql('a.antenne_id');
        return $this->db->all(
            "SELECT a.uuid, a.start_date, a.end_date, a.status, c.matricule, c.first_name, c.last_name, an.name AS antenne_name,
                    (SELECT MAX(n.night_date) FROM boarding_nights n WHERE n.admission_id = a.id) AS last_night
             FROM boarding_admissions a JOIN children c ON c.id = a.child_id JOIN antennes an ON an.id = a.antenne_id
             WHERE $cond AND a.status = ? ORDER BY c.last_name, c.first_name LIMIT 500",
            array_merge($p, [$status === 'ENDED' ? 'ENDED' : 'ACTIVE'])
        );
    }

    /** Enfants inscrits du périmètre sans admission active, filtrés par nom/matricule (liste vide sans recherche). @return list<array<string,mixed>> */
    public function candidates(Actor $actor, string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        $like = '%' . addcslashes($q, '%_\\') . '%';
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM children c
             WHERE $cond AND c.status = 'INSCRIT' AND (c.last_name LIKE ? OR c.first_name LIKE ? OR c.matricule LIKE ?)
               AND NOT EXISTS (SELECT 1 FROM boarding_admissions a WHERE a.child_id = c.id AND a.status = 'ACTIVE')
             ORDER BY c.last_name, c.first_name LIMIT 20",
            array_merge($p, [$like, $like, $like])
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function admit(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'boarding.manage');
        $child = $this->children->findByUuidInScope((string) ($in['child'] ?? ''), $actor->scope);
        if ($child === null || $child['status'] !== 'INSCRIT') {
            throw new ValidationException(['child' => 'Enfant invalide : il doit être inscrit et dans votre périmètre.']);
        }
        $start = $this->date((string) ($in['start_date'] ?? ''), -30, 30, 'start_date');
        $notes = trim((string) ($in['notes'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            throw new ValidationException(['notes' => 'Notes limitées à 1000 caractères.']);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $child, $start, $notes, $uuid, $request): void {
            $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$child['id']]);
            if ((int) $this->db->value("SELECT COUNT(*) FROM boarding_admissions WHERE child_id = ? AND status = 'ACTIVE'", [$child['id']]) > 0) {
                throw new ValidationException(['child' => 'Cet enfant est déjà admis à l\'internat.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->db->insert('boarding_admissions', [
                'uuid' => $uuid, 'child_id' => $child['id'], 'antenne_id' => $child['current_antenne_id'], 'start_date' => $start, 'status' => 'ACTIVE', 'active_key' => 1,
                'notes_enc' => $notes === '' ? null : $this->crypto->encrypt($notes, self::PURPOSE), 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit->log('boarding.admitted', $actor->id, 'boarding_admission', $uuid, null, ['child' => $child['uuid'], 'start_date' => $start], (int) $child['current_antenne_id'], $request);
        });
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    public function end(Actor $actor, string $uuid, array $in, Request $request): void
    {
        $this->need($actor, 'boarding.manage');
        $this->db->transaction(function () use ($actor, $uuid, $in, $request): void {
            $a = $this->db->one('SELECT * FROM boarding_admissions WHERE uuid = ? FOR UPDATE', [$uuid]);
            if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
                throw HttpException::notFound();
            }
            if ($a['status'] !== 'ACTIVE') {
                throw new ValidationException(['admission' => 'Cette admission est déjà clôturée.']);
            }
            $end = $this->date((string) ($in['end_date'] ?? ''), -30, 30, 'end_date');
            $reason = trim((string) ($in['reason'] ?? ''));
            if ($end < $a['start_date']) {
                throw new ValidationException(['end_date' => 'La sortie ne peut précéder l\'entrée.']);
            }
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
                throw new ValidationException(['reason' => 'Motif de sortie de 5 à 255 caractères.']);
            }
            $this->db->update('boarding_admissions', ['status' => 'ENDED', 'active_key' => null, 'end_date' => $end, 'end_reason' => $reason, 'ended_by' => $actor->id, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $a['id']]);
            $this->audit->log('boarding.ended', $actor->id, 'boarding_admission', $uuid, ['status' => 'ACTIVE'], ['end_date' => $end], (int) $a['antenne_id'], $request);
        });
    }

    /** @return array<string,mixed> admission + enfant ; 404 hors périmètre */
    public function find(Actor $actor, string $uuid): array
    {
        $a = $this->db->one(
            'SELECT a.*, c.uuid AS child_uuid, c.matricule, c.first_name, c.last_name, an.name AS antenne_name
             FROM boarding_admissions a JOIN children c ON c.id = a.child_id JOIN antennes an ON an.id = a.antenne_id WHERE a.uuid = ?',
            [$uuid]
        );
        if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
            throw HttpException::notFound();
        }
        $a['notes'] = $a['notes_enc'] === null ? '' : $this->crypto->decrypt((string) $a['notes_enc'], self::PURPOSE);
        unset($a['notes_enc']);
        return $a;
    }

    // ---------- suivi quotidien ----------

    /**
     * Entrées récentes. La santé n'est incluse (et la lecture journalisée) que pour `boarding.health`.
     * @param array<string,mixed> $adm @return list<array<string,mixed>>
     */
    public function entries(Actor $actor, array $adm, Request $request, int $days = 60): array
    {
        $health = $actor->can('boarding.health');
        $rows = $this->db->all(
            "SELECT e.uuid, e.entry_date, e.kind, e.content_enc, e.visibility, e.shared_at, e.share_reason, e.created_at, u.display_name AS author,
                    (SELECT x.uuid FROM boarding_entries x WHERE x.id = e.corrects_id) AS corrects_uuid,
                    EXISTS (SELECT 1 FROM boarding_entries y WHERE y.corrects_id = e.id) AS corrected
             FROM boarding_entries e JOIN users u ON u.id = e.author_id
             WHERE e.admission_id = ? AND e.entry_date >= ? " . ($health ? '' : "AND e.kind <> 'SANTE' ") . 'ORDER BY e.entry_date DESC, e.id DESC LIMIT 300',
            [$adm['id'], gmdate('Y-m-d', strtotime("-$days days"))]
        );
        $sawHealth = false;
        foreach ($rows as &$r) {
            $r['text'] = (string) (json_decode($this->crypto->decrypt((string) $r['content_enc'], self::PURPOSE), true)['text'] ?? '');
            unset($r['content_enc']);
            $sawHealth = $sawHealth || $r['kind'] === 'SANTE';
        }
        if ($sawHealth) {
            $this->access->logAccess($actor, (int) $adm['child_id'], 'boarding.health', null, $request->ip());
        }
        return $rows;
    }

    /** @param array<string,mixed> $in @return string uuid de l'entrée */
    public function addEntry(Actor $actor, string $admissionUuid, array $in, Request $request): string
    {
        $this->need($actor, 'boarding.log');
        $a = $this->find($actor, $admissionUuid);
        if ($a['status'] !== 'ACTIVE') {
            throw new ValidationException(['admission' => 'L\'admission est clôturée : plus de saisie.']);
        }
        $kind = (string) ($in['kind'] ?? '');
        if (!isset(self::KINDS[$kind])) {
            throw new ValidationException(['kind' => 'Type d\'entrée invalide.']);
        }
        if ($kind === 'SANTE') {
            $this->need($actor, 'boarding.health');
        }
        $text = trim((string) ($in['text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 2000) {
            throw new ValidationException(['text' => 'Texte de 1 à 2000 caractères.']);
        }
        $date = (string) ($in['entry_date'] ?? '') === '' ? gmdate('Y-m-d') : $this->date((string) $in['entry_date'], -self::BACKDATE_DAYS, 0, 'entry_date');
        if ($date < $a['start_date']) {
            throw new ValidationException(['entry_date' => 'Date antérieure à l\'entrée à l\'internat.']);
        }
        $corrects = null;
        if (($in['corrects'] ?? '') !== '') {
            $orig = $this->db->one('SELECT id, kind FROM boarding_entries WHERE uuid = ? AND admission_id = ?', [(string) $in['corrects'], $a['id']]);
            if ($orig === null || ($orig['kind'] === 'SANTE' && !$actor->can('boarding.health'))) {
                throw new ValidationException(['corrects' => 'Entrée à rectifier introuvable.']);
            }
            $corrects = (int) $orig['id'];
        }
        $parent = (string) ($in['visibility'] ?? 'TEAM') === 'PARENT';
        if ($parent && !in_array($kind, self::PARENT_AT_CREATION, true)) {
            throw new ValidationException(['visibility' => 'Ce type d\'entrée ne se partage pas à la saisie : demandez un partage motivé à la direction.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $uuid = Uuid::v4();
        $this->db->insert('boarding_entries', [
            'uuid' => $uuid, 'admission_id' => $a['id'], 'child_id' => $a['child_id'], 'antenne_id' => $a['antenne_id'], 'entry_date' => $date, 'kind' => $kind,
            'content_enc' => $this->crypto->encrypt(json_encode(['text' => $text], JSON_UNESCAPED_UNICODE), self::PURPOSE),
            'visibility' => $parent ? 'PARENT' : 'TEAM', 'shared_by' => $parent ? $actor->id : null, 'shared_at' => $parent ? $now : null,
            'share_reason' => $parent ? 'Suivi courant partagé par son auteur' : null, 'corrects_id' => $corrects, 'author_id' => $actor->id, 'created_at' => $now,
        ]);
        $this->audit->log('boarding.entry_added', $actor->id, 'boarding_entry', $uuid, null, ['kind' => $kind, 'visibility' => $parent ? 'PARENT' : 'TEAM'], (int) $a['antenne_id'], $request);
        if ($kind === 'INCIDENT') {
            $this->notifications->notifyPermissionHolders('boarding.manage', (int) $a['antenne_id'], 'Incident à l\'internat', 'Un incident a été saisi à l\'internat. Consultez le suivi pour le détail.', '/boarding/admissions/' . $a['uuid'], $actor->id);
        }
        return $uuid;
    }

    /** Partage (ou retrait) aux parents : acte motivé et journalisé. Jamais pour la santé. */
    public function setShare(Actor $actor, string $entryUuid, bool $share, string $reason, Request $request): void
    {
        $this->need($actor, 'boarding.share');
        $e = $this->db->one('SELECT * FROM boarding_entries WHERE uuid = ?', [$entryUuid]);
        if ($e === null || !$actor->scope->allows((int) $e['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ($e['kind'] === 'SANTE') {
            throw new ValidationException(['share' => 'Les entrées de santé ne sont jamais partagées via l\'internat.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif de 5 à 255 caractères.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('boarding_entries', $share
            ? ['visibility' => 'PARENT', 'shared_by' => $actor->id, 'shared_at' => $now, 'share_reason' => $reason]
            : ['visibility' => 'TEAM', 'shared_by' => null, 'shared_at' => null, 'share_reason' => null], ['id' => $e['id']]);
        $this->audit->log($share ? 'boarding.entry_shared' : 'boarding.entry_unshared', $actor->id, 'boarding_entry', $entryUuid, ['visibility' => $e['visibility']], ['reason' => $reason], (int) $e['antenne_id'], $request);
    }

    // ---------- appel du soir ----------

    /** @return list<array<string,mixed>> admissions actives à cette date, avec le statut déjà saisi */
    public function nightSheet(Actor $actor, string $date): array
    {
        [$cond, $p] = $actor->scope->sql('a.antenne_id');
        return $this->db->all(
            "SELECT a.uuid, c.matricule, c.first_name, c.last_name, n.status AS night_status
             FROM boarding_admissions a JOIN children c ON c.id = a.child_id LEFT JOIN boarding_nights n ON n.admission_id = a.id AND n.night_date = ?
             WHERE $cond AND a.start_date <= ? AND (a.end_date IS NULL OR a.end_date >= ?) ORDER BY c.last_name, c.first_name LIMIT 500",
            array_merge([$date], $p, [$date, $date])
        );
    }

    /** @param array<string,mixed> $statuses admissionUuid => statut ; @return int nombre de lignes enregistrées */
    public function recordNights(Actor $actor, string $date, array $statuses, Request $request): int
    {
        $this->need($actor, 'boarding.log');
        $date = $this->date($date, -self::BACKDATE_DAYS, 0, 'date');
        $valid = [];
        foreach ($this->nightSheet($actor, $date) as $row) {
            $valid[$row['uuid']] = true;
        }
        $n = 0;
        $antennes = [];
        $this->db->transaction(function () use ($actor, $date, $statuses, $valid, &$n, &$antennes): void {
            foreach ($statuses as $uuid => $st) {
                if (!is_string($uuid) || !isset($valid[$uuid]) || !is_string($st) || !isset(self::NIGHTS[$st])) {
                    if (is_string($st) && $st === '') {
                        continue; // non renseigné
                    }
                    throw new ValidationException(['night' => 'Appel invalide : admission ou statut inconnu pour cette date.']);
                }
                $a = $this->db->one('SELECT id, child_id, antenne_id FROM boarding_admissions WHERE uuid = ?', [$uuid]);
                $this->db->execute(
                    'INSERT INTO boarding_nights (admission_id, child_id, antenne_id, night_date, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)',
                    [$a['id'], $a['child_id'], $a['antenne_id'], $date, $st, $actor->id, gmdate('Y-m-d H:i:s')]
                );
                $antennes[(int) $a['antenne_id']] = true;
                $n++;
            }
        });
        foreach (array_keys($antennes) as $antenneId) {
            $this->audit->log('boarding.nights_recorded', $actor->id, 'boarding_night', $date, null, ['date' => $date, 'count' => $n], $antenneId, $request);
        }
        return $n;
    }

    /** @param array<string,mixed> $adm @return list<array<string,mixed>> */
    public function nights(array $adm, int $days = 30): array
    {
        return $this->db->all('SELECT night_date, status FROM boarding_nights WHERE admission_id = ? AND night_date >= ? ORDER BY night_date DESC', [$adm['id'], gmdate('Y-m-d', strtotime("-$days days"))]);
    }

    // ---------- utilitaires ----------

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    private function date(string $v, int $minDays, int $maxDays, string $field): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, new \DateTimeZone('UTC'));
        if ($d === false || $d->format('Y-m-d') !== $v) {
            throw new ValidationException([$field => 'Date invalide.']);
        }
        if ($v < gmdate('Y-m-d', strtotime("$minDays days")) || $v > gmdate('Y-m-d', strtotime("$maxDays days"))) {
            throw new ValidationException([$field => 'Date hors de la plage autorisée.']);
        }
        return $v;
    }
}
