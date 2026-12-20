<?php
declare(strict_types=1);

namespace App\Services\Aesh;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\BillingService;

/**
 * Formation AESH : vagues, candidats, candidatures/admissions, supports pédagogiques et suivi des paiements (via la facturation).
 * Périmètre d'antenne et permission vérifiés à chaque appel. Module d'adultes : aucune donnée d'enfant.
 */
final class AeshService
{
    public const COHORT_STATUSES = ['PLANIFIEE' => 'Planifiée', 'EN_COURS' => 'En cours', 'TERMINEE' => 'Terminée', 'ANNULEE' => 'Annulée'];
    public const ENROLLMENT_STATUSES = ['CANDIDAT' => 'Candidat', 'ADMIS' => 'Apprenant', 'REFUSE' => 'Refusé', 'ABANDON' => 'Abandon'];
    private const PURPOSE = 'aesh';
    private const TRANSITIONS = ['PLANIFIEE' => ['EN_COURS', 'ANNULEE'], 'EN_COURS' => ['TERMINEE', 'ANNULEE'], 'TERMINEE' => [], 'ANNULEE' => []];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
        private readonly BillingService $billing,
    ) {
    }

    public static function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    // ---------- vagues ----------

    /** @return list<array<string,mixed>> */
    public function cohorts(Actor $actor): array
    {
        self::need($actor, 'aesh.view');
        [$cond, $p] = $actor->scope->sql('c.antenne_id');
        return $this->db->all(
            "SELECT c.uuid, c.name, c.start_date, c.end_date, c.capacity, c.fee, c.status, a.name AS antenne_name,
                    (SELECT COUNT(*) FROM aesh_enrollments e WHERE e.cohort_id = c.id AND e.status = 'ADMIS') AS learners,
                    (SELECT COUNT(*) FROM aesh_enrollments e WHERE e.cohort_id = c.id AND e.status = 'CANDIDAT') AS pending
             FROM aesh_cohorts c JOIN antennes a ON a.id = c.antenne_id WHERE $cond ORDER BY c.start_date DESC LIMIT 200",
            $p
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function createCohort(Actor $actor, array $in, Request $request): string
    {
        self::need($actor, 'aesh.manage');
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $name = trim((string) ($in['name'] ?? ''));
        $start = $this->date((string) ($in['start_date'] ?? ''), 'start_date');
        $end = $this->date((string) ($in['end_date'] ?? ''), 'end_date');
        $cap = filter_var($in['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $rawFee = trim((string) ($in['fee'] ?? ''));
        $fee = $rawFee === '' ? null : Money::parse($rawFee);
        $e = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $e['name'] = 'Nom de 2 à 120 caractères.';
        } elseif ($this->db->one('SELECT id FROM aesh_cohorts WHERE antenne_id = ? AND name = ?', [$antenne['id'], $name]) !== null) {
            $e['name'] = 'Une vague porte déjà ce nom dans cette antenne.';
        }
        if ($end <= $start) {
            $e['end_date'] = 'La fin doit suivre le début.';
        }
        if ($cap === false) {
            $e['capacity'] = 'Capacité de 1 à 500.';
        }
        if ($rawFee !== '' && ($fee === null || $fee <= 0)) {
            $e['fee'] = 'Frais : entier positif en FCFA (facultatif).';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('aesh_cohorts', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'name' => $name, 'start_date' => $start, 'end_date' => $end, 'capacity' => $cap, 'fee' => $fee, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('aesh.cohort_created', $actor->id, 'aesh_cohort', $uuid, null, ['name' => $name], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function cohort(Actor $actor, string $uuid): array
    {
        self::need($actor, 'aesh.view');
        $c = $this->db->one('SELECT c.*, a.name AS antenne_name FROM aesh_cohorts c JOIN antennes a ON a.id = c.antenne_id WHERE c.uuid = ?', [$uuid]);
        if ($c === null || !$actor->scope->allows((int) $c['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $c;
    }

    public function setCohortStatus(Actor $actor, string $uuid, string $status, Request $request): void
    {
        self::need($actor, 'aesh.manage');
        $c = $this->cohort($actor, $uuid);
        if (!in_array($status, self::TRANSITIONS[$c['status']] ?? [], true)) {
            throw new ValidationException(['status' => 'Changement de statut impossible.']);
        }
        $this->db->update('aesh_cohorts', ['status' => $status, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $c['id']]);
        $this->audit->log('aesh.cohort_status', $actor->id, 'aesh_cohort', $uuid, ['status' => $c['status']], ['status' => $status], (int) $c['antenne_id'], $request);
    }

    // ---------- candidats ----------

    /** @return list<array<string,mixed>> */
    public function candidates(Actor $actor, string $q = ''): array
    {
        self::need($actor, 'aesh.view');
        [$cond, $p] = $actor->scope->sql('c.antenne_id');
        $q = trim($q);
        if ($q !== '') {
            $cond .= ' AND (c.last_name LIKE ? OR c.first_name LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $p = array_merge($p, [$like, $like]);
        }
        return $this->db->all("SELECT c.uuid, c.last_name, c.first_name, c.phone, c.email, a.name AS antenne_name FROM aesh_candidates c JOIN antennes a ON a.id = c.antenne_id WHERE $cond ORDER BY c.last_name, c.first_name LIMIT 200", $p);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function createCandidate(Actor $actor, array $in, Request $request): string
    {
        self::need($actor, 'aesh.manage');
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $last = trim((string) ($in['last_name'] ?? ''));
        $first = trim((string) ($in['first_name'] ?? ''));
        $phone = trim((string) ($in['phone'] ?? ''));
        $email = trim((string) ($in['email'] ?? ''));
        $birth = trim((string) ($in['birth_date'] ?? ''));
        $notes = trim((string) ($in['notes'] ?? ''));
        $e = [];
        foreach (['last_name' => $last, 'first_name' => $first] as $k => $v) {
            if (mb_strlen($v) < 1 || mb_strlen($v) > 80) {
                $e[$k] = 'Obligatoire (80 caractères maximum).';
            }
        }
        if (!preg_match('/^\+?[0-9 ]{8,20}$/', $phone)) {
            $e['phone'] = 'Téléphone invalide.';
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
            $e['email'] = 'E-mail invalide.';
        }
        if ($birth !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
            if ($d === false || $d->format('Y-m-d') !== $birth || $birth > gmdate('Y-m-d', strtotime('-16 years'))) {
                $e['birth_date'] = 'Date de naissance invalide (16 ans minimum).';
            }
        }
        if (mb_strlen($notes) > 2000) {
            $e['notes'] = '2000 caractères maximum.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('aesh_candidates', [
            'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'last_name' => mb_strtoupper($last), 'first_name' => $first, 'birth_date' => $birth === '' ? null : $birth, 'phone' => $phone,
            'email' => $email === '' ? null : $email, 'notes_enc' => $notes === '' ? null : $this->crypto->encrypt($notes, self::PURPOSE), 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('aesh.candidate_created', $actor->id, 'aesh_candidate', $uuid, null, null, (int) $antenne['id'], $request);
        return $uuid;
    }

    // ---------- candidatures ----------

    /** Apprenants et candidats d'une vague. @return list<array<string,mixed>> */
    public function enrollments(Actor $actor, array $cohort): array
    {
        self::need($actor, 'aesh.view');
        return $this->db->all(
            "SELECT e.uuid, e.status, e.decision_reason, e.result, e.result_average, e.result_validated_at, e.invoice_id, c.last_name, c.first_name, c.phone, i.uuid AS invoice_uuid, i.status AS invoice_status, i.total, i.paid_total,
                    cf.uuid AS certificate_uuid, cf.revoked_at
             FROM aesh_enrollments e JOIN aesh_candidates c ON c.id = e.candidate_id LEFT JOIN invoices i ON i.id = e.invoice_id LEFT JOIN aesh_certificates cf ON cf.enrollment_id = e.id
             WHERE e.cohort_id = ? ORDER BY FIELD(e.status, 'ADMIS', 'CANDIDAT', 'REFUSE', 'ABANDON'), c.last_name, c.first_name",
            [$cohort['id']]
        );
    }

    public function apply(Actor $actor, string $cohortUuid, string $candidateUuid, Request $request): string
    {
        self::need($actor, 'aesh.manage');
        $cohort = $this->cohort($actor, $cohortUuid);
        if (in_array($cohort['status'], ['TERMINEE', 'ANNULEE'], true)) {
            throw new ValidationException(['cohort' => 'Cette vague n\'accepte plus de candidatures.']);
        }
        $cand = $this->db->one('SELECT id, antenne_id FROM aesh_candidates WHERE uuid = ?', [$candidateUuid]);
        if ($cand === null || (int) $cand['antenne_id'] !== (int) $cohort['antenne_id']) {
            throw new ValidationException(['candidate' => 'Candidat inconnu pour l\'antenne de cette vague.']);
        }
        if ($this->db->one('SELECT id FROM aesh_enrollments WHERE candidate_id = ? AND cohort_id = ?', [$cand['id'], $cohort['id']]) !== null) {
            throw new ValidationException(['candidate' => 'Cette personne a déjà une candidature dans cette vague.']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('aesh_enrollments', ['uuid' => $uuid, 'candidate_id' => $cand['id'], 'cohort_id' => $cohort['id'], 'antenne_id' => $cohort['antenne_id'], 'status' => 'CANDIDAT', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('aesh.applied', $actor->id, 'aesh_enrollment', $uuid, null, ['cohort' => $cohortUuid], (int) $cohort['antenne_id'], $request);
        return $uuid;
    }

    /** Fiche d'un apprenant. @return array<string,mixed> */
    public function enrollment(Actor $actor, string $uuid): array
    {
        self::need($actor, 'aesh.view');
        $e = $this->db->one(
            'SELECT e.*, c.last_name, c.first_name, c.phone, c.email, c.birth_date, c.notes_enc, co.uuid AS cohort_uuid, co.name AS cohort_name, co.fee AS cohort_fee, co.status AS cohort_status,
                    i.uuid AS invoice_uuid, i.status AS invoice_status, i.total, i.paid_total
             FROM aesh_enrollments e JOIN aesh_candidates c ON c.id = e.candidate_id JOIN aesh_cohorts co ON co.id = e.cohort_id LEFT JOIN invoices i ON i.id = e.invoice_id WHERE e.uuid = ?',
            [$uuid]
        );
        if ($e === null || !$actor->scope->allows((int) $e['antenne_id'])) {
            throw HttpException::notFound();
        }
        $e['notes'] = $e['notes_enc'] === null ? '' : $this->crypto->decrypt((string) $e['notes_enc'], self::PURPOSE);
        unset($e['notes_enc']);
        return $e;
    }

    /** Décision d'admission ou de refus (motif obligatoire pour un refus) ; capacité de la vague respectée. */
    public function decide(Actor $actor, string $uuid, bool $admit, string $reason, Request $request): void
    {
        self::need($actor, 'aesh.manage');
        $this->db->transaction(function () use ($actor, $uuid, $admit, $reason, $request): void {
            $e = $this->db->one('SELECT * FROM aesh_enrollments WHERE uuid = ? FOR UPDATE', [$uuid]);
            if ($e === null || !$actor->scope->allows((int) $e['antenne_id'])) {
                throw HttpException::notFound();
            }
            if ($e['status'] !== 'CANDIDAT') {
                throw new ValidationException(['status' => 'Cette candidature est déjà tranchée.']);
            }
            $reason = trim($reason);
            if (!$admit && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
                throw new ValidationException(['reason' => 'Motif du refus : 5 à 255 caractères.']);
            }
            if ($admit) {
                $cohort = $this->db->one('SELECT * FROM aesh_cohorts WHERE id = ? FOR UPDATE', [$e['cohort_id']]);
                if (in_array($cohort['status'], ['TERMINEE', 'ANNULEE'], true)) {
                    throw new ValidationException(['status' => 'Vague close.']);
                }
                if ((int) $this->db->value("SELECT COUNT(*) FROM aesh_enrollments WHERE cohort_id = ? AND status = 'ADMIS'", [$e['cohort_id']]) >= (int) $cohort['capacity']) {
                    throw new ValidationException(['status' => 'Capacité de la vague atteinte.']);
                }
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('aesh_enrollments', ['status' => $admit ? 'ADMIS' : 'REFUSE', 'decided_by' => $actor->id, 'decided_at' => $now, 'decision_reason' => $admit ? null : $reason, 'updated_at' => $now], ['id' => $e['id']]);
            $this->audit->log($admit ? 'aesh.admitted' : 'aesh.refused', $actor->id, 'aesh_enrollment', $uuid, null, null, (int) $e['antenne_id'], $request);
        });
    }

    public function abandon(Actor $actor, string $uuid, string $reason, Request $request): void
    {
        self::need($actor, 'aesh.manage');
        $e = $this->enrollment($actor, $uuid);
        $reason = trim($reason);
        if ($e['status'] !== 'ADMIS' || $e['result_validated_at'] !== null) {
            throw new ValidationException(['status' => 'Seul un apprenant sans résultat validé peut abandonner.']);
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        $this->db->update('aesh_enrollments', ['status' => 'ABANDON', 'decision_reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => gmdate('Y-m-d H:i:s'), 'result' => null, 'result_average' => null, 'result_proposed_by' => null, 'result_proposed_at' => null, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $e['id']]);
        $this->audit->log('aesh.abandoned', $actor->id, 'aesh_enrollment', $uuid, null, null, (int) $e['antenne_id'], $request);
    }

    // ---------- paiements (via la facturation) ----------

    /** Services du catalogue de catégorie Formation. @return list<array<string,mixed>> */
    public function formationServices(Actor $actor): array
    {
        self::need($actor, 'billing.manage');
        return $this->db->all("SELECT uuid, label FROM service_catalog WHERE is_active = 1 AND category = 'FORMATION' ORDER BY label");
    }

    /** Crée le payeur et un brouillon de facture (frais de la vague ou tarif du catalogue). Jamais émis automatiquement. */
    public function bill(Actor $actor, string $uuid, string $serviceUuid, Request $request): string
    {
        self::need($actor, 'billing.manage');
        self::need($actor, 'aesh.view');
        $e = $this->enrollment($actor, $uuid);
        if ($e['status'] !== 'ADMIS') {
            throw new ValidationException(['status' => 'Seul un apprenant admis se facture.']);
        }
        if ($e['invoice_id'] !== null) {
            throw new ValidationException(['invoice' => 'Cet apprenant a déjà une facture.']);
        }
        $svc = $this->db->one("SELECT uuid FROM service_catalog WHERE uuid = ? AND is_active = 1 AND category = 'FORMATION'", [$serviceUuid]);
        if ($svc === null) {
            throw new ValidationException(['service' => 'Choisissez un service du catalogue de catégorie Formation.']);
        }
        $antenne = $this->db->one('SELECT uuid FROM antennes WHERE id = ?', [$e['antenne_id']]);
        return $this->db->transaction(function () use ($actor, $e, $antenne, $svc, $request): string {
            $now = gmdate('Y-m-d H:i:s');
            $payerUuid = Uuid::v4();
            $payerId = $this->db->insert('payers', ['uuid' => $payerUuid, 'antenne_id' => $e['antenne_id'], 'type' => 'AUTRE', 'name' => mb_substr('Formation AESH — ' . $e['last_name'] . ' ' . $e['first_name'], 0, 160), 'contact' => $e['phone'], 'is_active' => 1, 'created_at' => $now]);
            $inv = $this->billing->createDraft($actor, ['antenne' => $antenne['uuid'], 'payer' => $payerUuid], $request);
            $this->billing->addLine($actor, $inv, ['service' => $svc['uuid'], 'qty' => 1, 'unit_price' => $e['cohort_fee'] === null ? '' : (string) $e['cohort_fee'], 'description' => mb_substr('Formation AESH — ' . $e['cohort_name'], 0, 200)], $request);
            $invId = (int) $this->db->value('SELECT id FROM invoices WHERE uuid = ?', [$inv]);
            $this->db->update('aesh_enrollments', ['payer_id' => $payerId, 'invoice_id' => $invId, 'updated_at' => $now], ['id' => $e['id']]);
            $this->audit->log('aesh.billed', $actor->id, 'aesh_enrollment', $e['uuid'], null, ['invoice' => $inv], (int) $e['antenne_id'], $request);
            return $inv;
        });
    }

    // ---------- supports pédagogiques ----------

    /** @return list<array<string,mixed>> */
    public function materials(array $cohort): array
    {
        return $this->db->all('SELECT m.uuid, m.title, m.url, m.created_at FROM aesh_materials m WHERE m.cohort_id = ? ORDER BY m.id DESC', [$cohort['id']]);
    }

    public function addMaterial(Actor $actor, string $cohortUuid, string $title, string $url, Request $request): void
    {
        self::need($actor, 'aesh.manage');
        $cohort = $this->cohort($actor, $cohortUuid);
        $title = trim($title);
        $url = trim($url);
        $parts = parse_url($url);
        if (mb_strlen($title) < 2 || mb_strlen($title) > 150 || mb_strlen($url) > 500 || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\s"\'<>]/', $url)) {
            throw new ValidationException(['url' => 'Titre de 2 à 150 caractères et lien https:// valide (sans identifiants) requis.']);
        }
        $this->db->insert('aesh_materials', ['uuid' => Uuid::v4(), 'cohort_id' => $cohort['id'], 'antenne_id' => $cohort['antenne_id'], 'title' => $title, 'url' => $url, 'added_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('aesh.material_added', $actor->id, 'aesh_cohort', $cohortUuid, null, ['title' => $title], (int) $cohort['antenne_id'], $request);
    }

    private function date(string $v, string $key): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            throw new ValidationException([$key => 'Date invalide.']);
        }
        return $v;
    }
}
