<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Catalogue, tarifs, payeurs, factures et avoirs. Une facture émise est immuable (corrigée par avoir) ;
 * l'émission crée l'écriture comptable dans la même transaction.
 */
final class BillingService
{
    public const PAYER_TYPES = ['FAMILLE' => 'Famille', 'EMPLOYEUR' => 'Employeur', 'ASSURANCE' => 'Assurance', 'ONG' => 'ONG / bailleur', 'AUTRE' => 'Autre'];
    public const CATEGORIES = [
        'INSCRIPTION' => ['Inscription', '7061'], 'SCOLARITE' => ['Scolarité', '7062'], 'MENSUALITE' => ['Mensualité', '7062'], 'THERAPIE' => ['Thérapie', '7063'],
        'RESTAURATION' => ['Restauration', '7064'], 'TRANSPORT' => ['Transport', '7065'], 'ACTIVITE' => ['Activité', '7066'], 'INTERNAT' => ['Internat', '7067'], 'FORMATION' => ['Formation', '7068'],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly SequenceService $seq,
        private readonly AccountingService $acct,
        private readonly AuditLogger $audit,
    ) {
    }

    // ---------- payeurs ----------

    /** @param array<string,mixed> $in @return string uuid */
    public function createPayer(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->antenne($actor, (string) ($in['antenne'] ?? ''));
        $errors = [];
        $type = (string) ($in['type'] ?? '');
        $name = trim((string) ($in['name'] ?? ''));
        if (!isset(self::PAYER_TYPES[$type])) {
            $errors['type'] = 'Type invalide.';
        }
        if ($name === '' || mb_strlen($name) > 160) {
            $errors['name'] = 'Nom obligatoire (160 caractères maximum).';
        }
        $contact = mb_substr(trim((string) ($in['contact'] ?? '')), 0, 160);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $this->db->insert('payers', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'type' => $type, 'name' => $name, 'contact' => $contact === '' ? null : $contact, 'is_active' => 1, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('billing.payer_created', $actor->id, 'payer', $uuid, null, ['type' => $type], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function payers(Actor $actor, ?int $antenneId = null): array
    {
        [$cond, $p] = $actor->scope->sql('p.antenne_id');
        $sql = "SELECT p.*, a.name AS antenne_name FROM payers p JOIN antennes a ON a.id = p.antenne_id WHERE p.is_active = 1 AND $cond";
        if ($antenneId !== null) {
            $sql .= ' AND p.antenne_id = ?';
            $p[] = $antenneId;
        }
        return $this->db->all($sql . ' ORDER BY p.name LIMIT 500', $p);
    }

    // ---------- catalogue et tarifs ----------

    /** @param array<string,mixed> $in @return string uuid */
    public function createService(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('catalog.manage')) {
            throw HttpException::forbidden();
        }
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        $label = trim((string) ($in['label'] ?? ''));
        $cat = (string) ($in['category'] ?? '');
        $errors = [];
        if (!preg_match('/^[A-Z0-9_]{2,30}$/', $code)) {
            $errors['code'] = 'Code : 2 à 30 caractères (A-Z, 0-9, _).';
        } elseif ($this->db->one('SELECT id FROM service_catalog WHERE code = ?', [$code]) !== null) {
            $errors['code'] = 'Ce code existe déjà.';
        }
        if ($label === '' || mb_strlen($label) > 160) {
            $errors['label'] = 'Libellé obligatoire (160 caractères maximum).';
        }
        if (!isset(self::CATEGORIES[$cat])) {
            $errors['category'] = 'Catégorie invalide.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $acc = $this->db->one('SELECT id FROM accounts WHERE code = ?', [self::CATEGORIES[$cat][1]]) ?? throw new ValidationException(['category' => 'Compte de produit introuvable.']);
        $uuid = Uuid::v4();
        $this->db->insert('service_catalog', ['uuid' => $uuid, 'code' => $code, 'label' => $label, 'category' => $cat, 'revenue_account_id' => $acc['id'], 'is_active' => 1, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('catalog.service_created', $actor->id, 'service', $uuid, null, ['code' => $code], null, $request);
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function services(): array
    {
        return $this->db->all('SELECT s.*, a.code AS account_code FROM service_catalog s JOIN accounts a ON a.id = s.revenue_account_id WHERE s.is_active = 1 ORDER BY s.category, s.label');
    }

    /** Fixe (ou remplace) le tarif d'un service pour une année scolaire. Sans effet sur les factures déjà émises. */
    public function setTariff(Actor $actor, string $serviceUuid, string $yearUuid, string $antenneUuid, string $amountRaw, Request $request): void
    {
        if (!$actor->can('catalog.manage')) {
            throw HttpException::forbidden();
        }
        $service = $this->db->one('SELECT * FROM service_catalog WHERE uuid = ? AND is_active = 1', [$serviceUuid]) ?? throw new ValidationException(['service' => 'Service inconnu.']);
        $year = $this->db->one('SELECT * FROM school_years WHERE uuid = ?', [$yearUuid]) ?? throw new ValidationException(['year' => 'Année scolaire inconnue.']);
        $antenneId = null;
        if ($antenneUuid !== '') {
            $antenneId = (int) $this->antenne($actor, $antenneUuid)['id'];
        } elseif (!$actor->scope->isAll()) {
            throw new ValidationException(['antenne' => 'Un tarif général est réservé au périmètre « toutes antennes ».']);
        }
        $amount = Money::parse($amountRaw);
        if ($amount === null || $amount <= 0) {
            throw new ValidationException(['amount' => 'Montant : entier positif en FCFA, sans décimales.']);
        }
        $this->db->execute(
            'INSERT INTO tariffs (service_id, school_year_id, antenne_id, antenne_key, amount, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), created_by = VALUES(created_by), created_at = VALUES(created_at)',
            [$service['id'], $year['id'], $antenneId, $antenneId ?? 0, $amount, $actor->id, gmdate('Y-m-d H:i:s')]
        );
        $this->audit->log('catalog.tariff_set', $actor->id, 'service', $service['uuid'], null, ['year' => $year['label'], 'antenne_id' => $antenneId, 'amount' => $amount], $antenneId, $request);
    }

    /** @return list<array<string,mixed>> */
    public function tariffs(Actor $actor): array
    {
        $rows = $this->db->all(
            'SELECT t.amount, t.antenne_id, s.label AS service, s.code, y.label AS year_label, a.name AS antenne_name FROM tariffs t
             JOIN service_catalog s ON s.id = t.service_id JOIN school_years y ON y.id = t.school_year_id LEFT JOIN antennes a ON a.id = t.antenne_id ORDER BY y.start_date DESC, s.label LIMIT 500'
        );
        return array_values(array_filter($rows, static fn (array $r): bool => $r['antenne_id'] === null || $actor->scope->allows((int) $r['antenne_id'])));
    }

    private function tariffFor(int $serviceId, ?int $yearId, int $antenneId): ?int
    {
        if ($yearId === null) {
            return null;
        }
        $v = $this->db->value('SELECT amount FROM tariffs WHERE service_id = ? AND school_year_id = ? AND antenne_id = ?', [$serviceId, $yearId, $antenneId])
            ?? $this->db->value('SELECT amount FROM tariffs WHERE service_id = ? AND school_year_id = ? AND antenne_id IS NULL', [$serviceId, $yearId]);
        return $v === null || $v === false ? null : (int) $v;
    }

    // ---------- factures ----------

    /** @return array<string,mixed> */
    private function antenne(Actor $actor, string $uuid): array
    {
        $a = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [$uuid]);
        if ($a === null || !$actor->scope->allows((int) $a['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        return $a;
    }

    /** @param array<string,mixed> $in @return string uuid (idempotent sur idempotency_key) */
    public function createDraft(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->antenne($actor, (string) ($in['antenne'] ?? ''));
        $key = $this->key($in);
        if ($key !== null && ($existing = $this->db->one('SELECT uuid, created_by FROM invoices WHERE idempotency_key = ?', [$key])) !== null) {
            if ((int) $existing['created_by'] !== $actor->id) {
                throw new ValidationException(['key' => 'Clé de requête déjà utilisée.']);
            }
            return $existing['uuid'];
        }
        $payer = $this->db->one('SELECT * FROM payers WHERE uuid = ? AND is_active = 1', [(string) ($in['payer'] ?? '')]);
        if ($payer === null || (int) $payer['antenne_id'] !== (int) $antenne['id']) {
            throw new ValidationException(['payer' => 'Payeur invalide pour cette antenne.']);
        }
        $year = null;
        if (($in['school_year'] ?? '') !== '') {
            $year = $this->db->one('SELECT id FROM school_years WHERE uuid = ?', [(string) $in['school_year']]) ?? throw new ValidationException(['school_year' => 'Année scolaire inconnue.']);
        }
        $due = trim((string) ($in['due_date'] ?? ''));
        if ($due !== '' && $this->date($due) === null) {
            throw new ValidationException(['due_date' => 'Date d\'échéance invalide.']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('invoices', [
            'uuid' => $uuid, 'kind' => 'FACTURE', 'status' => 'BROUILLON', 'antenne_id' => $antenne['id'], 'school_year_id' => $year['id'] ?? null, 'payer_id' => $payer['id'],
            'due_date' => $due === '' ? null : $due, 'idempotency_key' => $key, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('billing.draft_created', $actor->id, 'invoice', $uuid, null, null, (int) $antenne['id'], $request);
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    private function key(array $in): ?string
    {
        $k = trim((string) ($in['idempotency_key'] ?? ''));
        return $k !== '' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k) ? $k : null;
    }

    /** @return array<string,mixed> facture visible (périmètre) sinon 404 */
    public function find(Actor $actor, string $uuid, bool $lock = false): array
    {
        $i = $this->db->one(
            'SELECT i.*, p.name AS payer_name, p.uuid AS payer_uuid, a.name AS antenne_name FROM invoices i JOIN payers p ON p.id = i.payer_id JOIN antennes a ON a.id = i.antenne_id WHERE i.uuid = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$uuid]
        );
        if ($i === null || !$actor->scope->allows((int) $i['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $i;
    }

    /** @return array<string,mixed> */
    public function show(Actor $actor, string $uuid): array
    {
        $i = $this->find($actor, $uuid);
        $i['lines'] = $this->db->all(
            'SELECT l.*, s.label AS service_label, s.uuid AS service_uuid, c.matricule FROM invoice_lines l JOIN service_catalog s ON s.id = l.service_id LEFT JOIN children c ON c.id = l.child_id WHERE l.invoice_id = ? ORDER BY l.line_no',
            [$i['id']]
        );
        $i['balance'] = (int) $i['total'] - (int) $i['paid_total'] - (int) $i['credited_total'];
        $i['allocations'] = $this->db->all('SELECT a.amount, a.created_at, p.receipt_no, p.uuid AS payment_uuid FROM payment_allocations a JOIN payments p ON p.id = a.payment_id WHERE a.invoice_id = ? ORDER BY a.id', [$i['id']]);
        $i['credit_notes'] = $this->db->all("SELECT uuid, number, total, issue_date FROM invoices WHERE credit_for_invoice_id = ? AND status = 'EMISE' ORDER BY id", [$i['id']]);
        $i['entry_uuid'] = $i['journal_entry_id'] === null ? null : $this->db->value('SELECT uuid FROM journal_entries WHERE id = ?', [$i['journal_entry_id']]);
        return $i;
    }

    /** @return list<array<string,mixed>> */
    public function list(Actor $actor, string $status, string $q): array
    {
        [$cond, $p] = $actor->scope->sql('i.antenne_id');
        $sql = "SELECT i.*, p.name AS payer_name, (i.total - i.paid_total - i.credited_total) AS balance FROM invoices i JOIN payers p ON p.id = i.payer_id WHERE $cond";
        if (in_array($status, ['BROUILLON', 'EMISE', 'ANNULEE'], true)) {
            $sql .= ' AND i.status = ?';
            $p[] = $status;
        } elseif ($status === 'IMPAYEES') {
            $sql .= " AND i.status = 'EMISE' AND i.kind = 'FACTURE' AND i.total > i.paid_total + i.credited_total";
        }
        if ($q !== '') {
            $sql .= ' AND (p.name LIKE ? OR i.number LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($p, $like, $like);
        }
        return $this->db->all($sql . ' ORDER BY COALESCE(i.due_date, i.created_at) LIMIT 200', $p);
    }

    /** @return list<array<string,mixed>> enfants proposés à la facturation : identité minimale, jamais de donnée clinique */
    public function childChoices(Actor $actor, int $antenneId): array
    {
        if (!$actor->scope->allows($antenneId)) {
            return [];
        }
        return $this->db->all("SELECT uuid, matricule, last_name, first_name FROM children WHERE current_antenne_id = ? AND status IN ('ADMIS','INSCRIT') ORDER BY last_name, first_name LIMIT 500", [$antenneId]);
    }

    /** @param array<string,mixed> $in */
    public function addLine(Actor $actor, string $uuid, array $in, Request $request): void
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $in, $request): void {
            $inv = $this->find($actor, $uuid, true);
            if ($inv['status'] !== 'BROUILLON' || $inv['kind'] !== 'FACTURE') {
                throw new ValidationException(['invoice' => 'Seul un brouillon peut être modifié.']);
            }
            $svc = $this->db->one('SELECT * FROM service_catalog WHERE uuid = ? AND is_active = 1', [(string) ($in['service'] ?? '')]) ?? throw new ValidationException(['service' => 'Service inconnu.']);
            $qty = (int) ($in['qty'] ?? 1);
            if ($qty < 1 || $qty > 999) {
                throw new ValidationException(['qty' => 'Quantité de 1 à 999.']);
            }
            $price = trim((string) ($in['unit_price'] ?? '')) === '' ? $this->tariffFor((int) $svc['id'], $inv['school_year_id'] === null ? null : (int) $inv['school_year_id'], (int) $inv['antenne_id']) : Money::parse((string) $in['unit_price']);
            if ($price === null || $price <= 0) {
                throw new ValidationException(['unit_price' => 'Aucun tarif applicable : saisissez un prix unitaire entier positif.']);
            }
            $gross = $qty * $price;
            $discount = trim((string) ($in['discount'] ?? '')) === '' ? 0 : Money::parse((string) $in['discount']);
            if ($discount === null || $discount > $gross) {
                throw new ValidationException(['discount' => 'Remise : entier entre 0 et le montant de la ligne.']);
            }
            if ($gross - $discount <= 0) {
                throw new ValidationException(['discount' => 'Une ligne ne peut pas être nulle ; utilisez un avoir ou ne la saisissez pas.']);
            }
            $childId = null;
            if (($in['child'] ?? '') !== '') {
                $c = $this->db->one('SELECT id, current_antenne_id, status FROM children WHERE uuid = ?', [(string) $in['child']]);
                if ($c === null || (int) $c['current_antenne_id'] !== (int) $inv['antenne_id'] || !in_array($c['status'], ['ADMIS', 'INSCRIT'], true)) {
                    throw new ValidationException(['child' => 'Enfant invalide pour cette antenne.']);
                }
                $childId = (int) $c['id'];
            }
            $desc = mb_substr(trim((string) ($in['description'] ?? '')) ?: $svc['label'], 0, 200);
            $no = (int) $this->db->value('SELECT COALESCE(MAX(line_no),0) + 1 FROM invoice_lines WHERE invoice_id = ?', [$inv['id']]);
            if ($no > 100) {
                throw new ValidationException(['invoice' => '100 lignes maximum par facture.']);
            }
            $this->db->insert('invoice_lines', ['invoice_id' => $inv['id'], 'line_no' => $no, 'child_id' => $childId, 'service_id' => $svc['id'], 'description' => $desc, 'qty' => $qty, 'unit_price' => $price, 'discount' => $discount, 'line_total' => $gross - $discount]);
            $this->recalc((int) $inv['id']);
            $this->audit->log('billing.line_added', $actor->id, 'invoice', $uuid, null, ['service' => $svc['code'], 'qty' => $qty, 'discount' => $discount], (int) $inv['antenne_id'], $request);
        });
    }

    public function removeLine(Actor $actor, string $uuid, int $lineNo, Request $request): void
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $lineNo, $request): void {
            $inv = $this->find($actor, $uuid, true);
            if ($inv['status'] !== 'BROUILLON') {
                throw new ValidationException(['invoice' => 'Seul un brouillon peut être modifié.']);
            }
            if ($this->db->execute('DELETE FROM invoice_lines WHERE invoice_id = ? AND line_no = ?', [$inv['id'], $lineNo]) === 0) {
                throw HttpException::notFound();
            }
            $this->recalc((int) $inv['id']);
            $this->audit->log('billing.line_removed', $actor->id, 'invoice', $uuid, null, ['line' => $lineNo], (int) $inv['antenne_id'], $request);
        });
    }

    private function recalc(int $invoiceId): void
    {
        $this->db->execute('UPDATE invoices SET total = (SELECT COALESCE(SUM(line_total),0) FROM invoice_lines WHERE invoice_id = ?), updated_at = ? WHERE id = ?', [$invoiceId, gmdate('Y-m-d H:i:s'), $invoiceId]);
    }

    public function cancelDraft(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $inv = $this->find($actor, $uuid, true);
            if ($inv['status'] !== 'BROUILLON') {
                throw new ValidationException(['invoice' => 'Une facture émise ne s\'annule que par un avoir.']);
            }
            $this->db->update('invoices', ['status' => 'ANNULEE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $inv['id']]);
            $this->audit->log('billing.draft_cancelled', $actor->id, 'invoice', $uuid, null, null, (int) $inv['antenne_id'], $request);
        });
    }

    /** Émission : numéro continu, écriture comptable (Dr 411 / Cr produits), tout dans une même transaction. */
    public function issue(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $inv = $this->find($actor, $uuid, true);
            if ($inv['status'] !== 'BROUILLON' || $inv['kind'] !== 'FACTURE') {
                throw new ValidationException(['invoice' => 'Cette facture ne peut pas être émise.']);
            }
            $byAccount = $this->db->all(
                'SELECT a.code, SUM(l.line_total) AS s FROM invoice_lines l JOIN service_catalog sc ON sc.id = l.service_id JOIN accounts a ON a.id = sc.revenue_account_id WHERE l.invoice_id = ? GROUP BY a.code ORDER BY a.code',
                [$inv['id']]
            );
            $total = (int) array_sum(array_column($byAccount, 's'));
            if ($byAccount === [] || $total <= 0 || $total !== (int) $inv['total']) {
                throw new ValidationException(['invoice' => 'La facture est vide ou incohérente.']);
            }
            $today = gmdate('Y-m-d');
            $no = $this->seq->next('FAC', (int) gmdate('Y'));
            $number = sprintf('FAC-%s-%06d', gmdate('Y'), $no);
            $lines = [['account' => '411', 'debit' => $total, 'label' => "Facture $number"]];
            foreach ($byAccount as $r) {
                $lines[] = ['account' => $r['code'], 'credit' => (int) $r['s'], 'label' => "Facture $number"];
            }
            $e = $this->acct->post('VT', $today, "Facture $number", (int) $inv['antenne_id'], 'INVOICE', $uuid, $lines, $actor->id);
            $this->db->update('invoices', [
                'status' => 'EMISE', 'number' => $number, 'issue_date' => $today, 'due_date' => $inv['due_date'] ?? gmdate('Y-m-d', strtotime('+30 days')),
                'issued_by' => $actor->id, 'issued_at' => gmdate('Y-m-d H:i:s'), 'journal_entry_id' => $e['id'], 'updated_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $inv['id']]);
            $this->audit->log('billing.issued', $actor->id, 'invoice', $uuid, null, ['number' => $number, 'total' => $total], (int) $inv['antenne_id'], $request);
        });
    }

    /**
     * Avoir partiel ou total sur la part NON encaissée d'une facture émise.
     * @param array<string,mixed> $in service (uuid), amount, reason, idempotency_key
     * @return string uuid de l'avoir
     */
    public function credit(Actor $actor, string $uuid, array $in, Request $request): string
    {
        if (!$actor->can('billing.credit')) {
            throw HttpException::forbidden();
        }
        $key = $this->key($in);
        if ($key !== null && ($ex = $this->db->one('SELECT uuid FROM invoices WHERE idempotency_key = ?', [$key])) !== null) {
            return $ex['uuid'];
        }
        $reason = trim((string) ($in['reason'] ?? ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif obligatoire (5 à 255 caractères).']);
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        if ($amount === null || $amount <= 0) {
            throw new ValidationException(['amount' => 'Montant : entier positif en FCFA.']);
        }
        return $this->db->transaction(function () use ($actor, $uuid, $in, $reason, $amount, $key, $request): string {
            $inv = $this->find($actor, $uuid, true);
            if ($inv['status'] !== 'EMISE' || $inv['kind'] !== 'FACTURE') {
                throw new ValidationException(['invoice' => 'Un avoir ne porte que sur une facture émise.']);
            }
            $unpaid = (int) $inv['total'] - (int) $inv['paid_total'] - (int) $inv['credited_total'];
            if ($amount > $unpaid) {
                throw new ValidationException(['amount' => 'L\'avoir ne peut excéder la part non encaissée (' . Money::format($unpaid) . ').']);
            }
            $svc = $this->db->one('SELECT sc.*, a.code AS account_code FROM service_catalog sc JOIN accounts a ON a.id = sc.revenue_account_id WHERE sc.uuid = ?', [(string) ($in['service'] ?? '')]) ?? throw new ValidationException(['service' => 'Choisissez le service concerné.']);
            $billed = (int) $this->db->value('SELECT COALESCE(SUM(line_total),0) FROM invoice_lines WHERE invoice_id = ? AND service_id = ?', [$inv['id'], $svc['id']]);
            $credited = (int) $this->db->value(
                "SELECT COALESCE(SUM(l.line_total),0) FROM invoices c JOIN invoice_lines l ON l.invoice_id = c.id WHERE c.credit_for_invoice_id = ? AND c.status = 'EMISE' AND l.service_id = ?",
                [$inv['id'], $svc['id']]
            );
            if ($billed === 0 || $amount > $billed - $credited) {
                throw new ValidationException(['amount' => 'Montant supérieur au solde créditable de ce service (' . Money::format(max(0, $billed - $credited)) . ').']);
            }
            $no = $this->seq->next('AVO', (int) gmdate('Y'));
            $number = sprintf('AVO-%s-%06d', gmdate('Y'), $no);
            $today = gmdate('Y-m-d');
            $e = $this->acct->post('VT', $today, "Avoir $number sur {$inv['number']}", (int) $inv['antenne_id'], 'CREDIT_NOTE', null, [
                ['account' => $svc['account_code'], 'debit' => $amount, 'label' => "Avoir $number"],
                ['account' => '411', 'credit' => $amount, 'label' => "Avoir $number"],
            ], $actor->id);
            $cu = Uuid::v4();
            $now = gmdate('Y-m-d H:i:s');
            $cid = $this->db->insert('invoices', [
                'uuid' => $cu, 'kind' => 'AVOIR', 'number' => $number, 'status' => 'EMISE', 'antenne_id' => $inv['antenne_id'], 'school_year_id' => $inv['school_year_id'], 'payer_id' => $inv['payer_id'],
                'issue_date' => $today, 'total' => $amount, 'credit_for_invoice_id' => $inv['id'], 'reason' => $reason, 'idempotency_key' => $key, 'journal_entry_id' => $e['id'],
                'created_by' => $actor->id, 'issued_by' => $actor->id, 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->db->insert('invoice_lines', ['invoice_id' => $cid, 'line_no' => 1, 'child_id' => null, 'service_id' => $svc['id'], 'description' => mb_substr('Avoir : ' . $reason, 0, 200), 'qty' => 1, 'unit_price' => $amount, 'discount' => 0, 'line_total' => $amount]);
            $this->db->update('invoices', ['credited_total' => (int) $inv['credited_total'] + $amount, 'updated_at' => $now], ['id' => $inv['id']]);
            $this->audit->log('billing.credit_issued', $actor->id, 'invoice', $cu, null, ['number' => $number, 'for' => $inv['number'], 'amount' => $amount], (int) $inv['antenne_id'], $request);
            return $cu;
        });
    }

    private function date(string $d): ?string
    {
        $o = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $o !== false && $o->format('Y-m-d') === $d ? $d : null;
    }
}
