<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Payment\PaymentProvider;

/**
 * Encaissements, affectations, remboursements, comptes financiers. Règles : jamais de paiement Mobile Money / en ligne CONFIRME sans verdict du prestataire ;
 * affectation sous verrou (paiement puis facture) ; chaque encaissement confirmé crée son mouvement de trésorerie et son écriture comptable dans la même transaction.
 */
final class PaymentService
{
    public const METHODS = ['ESPECES' => 'Espèces', 'VIREMENT' => 'Virement', 'CHEQUE' => 'Chèque', 'MOBILE_MONEY' => 'Mobile Money', 'EN_LIGNE' => 'Paiement en ligne'];
    public const ACCOUNT_TYPES = ['CAISSE' => ['Caisse', '571', 'CA'], 'BANQUE' => ['Banque', '521', 'BQ'], 'MOBILE_MONEY' => ['Mobile Money', '572', 'BQ']];
    private const REMOTE = ['MOBILE_MONEY', 'EN_LIGNE'];

    public function __construct(
        private readonly Database $db,
        private readonly SequenceService $seq,
        private readonly AccountingService $acct,
        private readonly AuditLogger $audit,
        private readonly PaymentProvider $provider,
    ) {
    }

    // ---------- comptes financiers ----------

    /** @param array<string,mixed> $in */
    public function createAccount(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('treasury.manage')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $type = (string) ($in['type'] ?? '');
        $name = trim((string) ($in['name'] ?? ''));
        if (!isset(self::ACCOUNT_TYPES[$type])) {
            throw new ValidationException(['type' => 'Type invalide.']);
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ValidationException(['name' => 'Nom obligatoire (120 caractères maximum).']);
        }
        if ($this->db->one('SELECT id FROM financial_accounts WHERE antenne_id = ? AND name = ?', [$antenne['id'], $name]) !== null) {
            throw new ValidationException(['name' => 'Ce nom existe déjà dans cette antenne.']);
        }
        $acc = $this->db->one('SELECT id FROM accounts WHERE code = ?', [self::ACCOUNT_TYPES[$type][1]]) ?? throw new ValidationException(['type' => 'Compte comptable introuvable.']);
        $uuid = Uuid::v4();
        $this->db->insert('financial_accounts', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'type' => $type, 'name' => $name, 'account_id' => $acc['id'], 'balance' => 0, 'is_active' => 1, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('treasury.account_created', $actor->id, 'financial_account', $uuid, null, ['type' => $type], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function accounts(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('f.antenne_id');
        return $this->db->all("SELECT f.*, a.name AS antenne_name FROM financial_accounts f JOIN antennes a ON a.id = f.antenne_id WHERE f.is_active = 1 AND $cond ORDER BY a.name, f.name", $p);
    }

    // ---------- encaissements ----------

    /** @param array<string,mixed> $in @return string uuid (idempotent sur idempotency_key) */
    public function record(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('payments.receive')) {
            throw HttpException::forbidden();
        }
        $key = $this->key($in);
        if ($key !== null && ($ex = $this->db->one('SELECT uuid, created_by FROM payments WHERE idempotency_key = ?', [$key])) !== null) {
            if ((int) $ex['created_by'] !== $actor->id) {
                throw new ValidationException(['key' => 'Clé de requête déjà utilisée.']);
            }
            return $ex['uuid'];
        }
        $errors = [];
        $payer = $this->db->one('SELECT * FROM payers WHERE uuid = ? AND is_active = 1', [(string) ($in['payer'] ?? '')]);
        if ($payer === null || !$actor->scope->allows((int) $payer['antenne_id'])) {
            throw new ValidationException(['payer' => 'Payeur introuvable.']);
        }
        $fa = $this->db->one('SELECT * FROM financial_accounts WHERE uuid = ? AND is_active = 1', [(string) ($in['account'] ?? '')]);
        if ($fa === null || (int) $fa['antenne_id'] !== (int) $payer['antenne_id']) {
            $errors['account'] = 'Compte financier invalide pour l\'antenne du payeur.';
        }
        $method = (string) ($in['method'] ?? '');
        if (!isset(self::METHODS[$method])) {
            $errors['method'] = 'Mode de paiement invalide.';
        } elseif ($fa !== null && !$this->compatible($method, $fa['type'])) {
            $errors['account'] = 'Ce mode de paiement n\'est pas compatible avec ce type de compte.';
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = 'Montant : entier positif en FCFA, sans décimales.';
        }
        $ref = mb_substr(trim((string) ($in['provider_ref'] ?? '')), 0, 80);
        if (in_array($method, self::REMOTE, true) && $ref === '') {
            $errors['provider_ref'] = 'Référence de transaction obligatoire pour ce mode de paiement.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $remote = in_array($method, self::REMOTE, true);
        $this->db->transaction(function () use ($actor, $payer, $fa, $method, $amount, $ref, $key, $uuid, $remote, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            // « EN_ATTENTE » : le chèque attend l'encaissement bancaire, le Mobile Money attend le prestataire, le virement attend d'être vu sur le relevé.
            $pid = $this->db->insert('payments', [
                'uuid' => $uuid, 'antenne_id' => $payer['antenne_id'], 'payer_id' => $payer['id'], 'financial_account_id' => $fa['id'], 'method' => $method, 'amount' => $amount,
                'received_at' => $now, 'status' => 'EN_ATTENTE', 'provider' => $remote ? $this->provider->name() : null, 'provider_ref' => $ref === '' ? null : $ref,
                'idempotency_key' => $key, 'created_by' => $actor->id, 'created_at' => $now,
            ]);
            $this->audit->log('payment.recorded', $actor->id, 'payment', $uuid, null, ['method' => $method, 'amount' => $amount], (int) $payer['antenne_id'], $request);
            if ($method === 'ESPECES') { // espèces : encaissées au guichet
                $this->confirmRow($actor, $this->db->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$pid]), 'CAISSIER', $request);
            }
        });
        return $uuid;
    }

    private function compatible(string $method, string $type): bool
    {
        return match ($method) {
            'ESPECES' => $type === 'CAISSE', 'VIREMENT', 'CHEQUE' => $type === 'BANQUE', 'MOBILE_MONEY' => $type === 'MOBILE_MONEY', 'EN_LIGNE' => $type !== 'CAISSE', default => false,
        };
    }

    /** @param array<string,mixed> $in */
    private function key(array $in): ?string
    {
        $k = trim((string) ($in['idempotency_key'] ?? ''));
        return $k !== '' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k) ? $k : null;
    }

    /** @return array<string,mixed> paiement visible, sinon 404 */
    public function find(Actor $actor, string $uuid, bool $lock = false): array
    {
        $p = $this->db->one(
            'SELECT p.*, y.name AS payer_name, y.uuid AS payer_uuid, f.name AS account_name, f.type AS account_type FROM payments p JOIN payers y ON y.id = p.payer_id JOIN financial_accounts f ON f.id = p.financial_account_id WHERE p.uuid = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$uuid]
        );
        if ($p === null || !$actor->scope->allows((int) $p['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $p;
    }

    /** @return array<string,mixed> */
    public function show(Actor $actor, string $uuid): array
    {
        $p = $this->find($actor, $uuid);
        $p['free'] = (int) $p['amount'] - (int) $p['allocated_total'] - (int) $p['refunded_total'];
        $p['allocations'] = $this->db->all('SELECT a.amount, a.created_at, i.number, i.uuid AS invoice_uuid FROM payment_allocations a JOIN invoices i ON i.id = a.invoice_id WHERE a.payment_id = ? ORDER BY a.id', [$p['id']]);
        $p['refunds'] = $this->db->all('SELECT uuid, amount, reason, status, created_at FROM refunds WHERE payment_id = ? ORDER BY id', [$p['id']]);
        $p['open_invoices'] = $this->db->all(
            "SELECT uuid, number, (total - paid_total - credited_total) AS balance FROM invoices WHERE payer_id = ? AND status = 'EMISE' AND kind = 'FACTURE' AND total > paid_total + credited_total ORDER BY due_date LIMIT 100",
            [$p['payer_id']]
        );
        return $p;
    }

    /** @return list<array<string,mixed>> */
    public function list(Actor $actor, string $status): array
    {
        [$cond, $p] = $actor->scope->sql('p.antenne_id');
        $sql = "SELECT p.*, y.name AS payer_name FROM payments p JOIN payers y ON y.id = p.payer_id WHERE $cond";
        if (in_array($status, ['EN_ATTENTE', 'CONFIRME', 'ECHOUE', 'ANNULE'], true)) {
            $sql .= ' AND p.status = ?';
            $p[] = $status;
        }
        return $this->db->all($sql . ' ORDER BY p.id DESC LIMIT 200', $p);
    }

    /** Confirmation d'un paiement non distant (virement vu au relevé, chèque encaissé). */
    public function confirm(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('payments.receive')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $p = $this->find($actor, $uuid, true);
            if ($p['status'] !== 'EN_ATTENTE') {
                throw new ValidationException(['payment' => 'Ce paiement n\'est plus en attente.']);
            }
            if (in_array($p['method'], self::REMOTE, true)) {
                $this->verifyRemote($actor, $p, $request);
                return;
            }
            $this->confirmRow($actor, $p, 'SAISIE_MANUELLE', $request);
        });
    }

    /** @param array<string,mixed> $p */
    private function verifyRemote(Actor $actor, array $p, Request $request): void
    {
        $verdict = $this->provider->verify((string) $p['provider_ref'], (int) $p['amount']);
        if ($verdict === PaymentProvider::FAILED) {
            $this->db->update('payments', ['status' => 'ECHOUE'], ['id' => $p['id']]);
            $this->audit->log('payment.failed', $actor->id, 'payment', $p['uuid'], null, ['provider' => $p['provider']], (int) $p['antenne_id'], $request);
            return;
        }
        if ($verdict !== PaymentProvider::CONFIRMED) {
            throw new ValidationException(['payment' => 'Confirmation du prestataire indisponible : le paiement reste EN ATTENTE. Aucune confirmation manuelle n\'est possible pour le Mobile Money.']);
        }
        $this->confirmRow($actor, $p, 'PRESTATAIRE', $request);
    }

    /** @param array<string,mixed> $p ligne verrouillée */
    private function confirmRow(Actor $actor, array $p, string $source, Request $request): void
    {
        $fa = $this->db->one('SELECT f.*, a.code AS acc_code FROM financial_accounts f JOIN accounts a ON a.id = f.account_id WHERE f.id = ? FOR UPDATE', [$p['financial_account_id']]);
        $amount = (int) $p['amount'];
        $no = $this->seq->next('REC', (int) gmdate('Y'));
        $receipt = sprintf('REC-%s-%06d', gmdate('Y'), $no);
        $today = gmdate('Y-m-d');
        $journal = self::ACCOUNT_TYPES[$fa['type']][2];
        $e = $this->acct->post($journal, $today, "Encaissement $receipt", (int) $p['antenne_id'], 'PAYMENT', $p['uuid'], [
            ['account' => $fa['acc_code'], 'debit' => $amount, 'label' => "Encaissement $receipt"],
            ['account' => '411', 'credit' => $amount, 'label' => "Encaissement $receipt"],
        ], $actor->id);
        $balance = (int) $fa['balance'] + $amount;
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('financial_accounts', ['balance' => $balance], ['id' => $fa['id']]);
        $this->db->insert('financial_transactions', ['financial_account_id' => $fa['id'], 'direction' => 'IN', 'amount' => $amount, 'occurred_at' => $now, 'source_type' => 'PAYMENT', 'source_id' => $p['uuid'], 'balance_after' => $balance]);
        $this->db->update('payments', ['status' => 'CONFIRME', 'receipt_no' => $receipt, 'confirmation_source' => $source, 'journal_entry_id' => $e['id'], 'received_at' => $now], ['id' => $p['id']]);
        $this->audit->log('payment.confirmed', $actor->id, 'payment', $p['uuid'], null, ['receipt' => $receipt, 'source' => $source, 'amount' => $amount], (int) $p['antenne_id'], $request);
    }

    public function cancelPending(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('payments.receive')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $p = $this->find($actor, $uuid, true);
            if ($p['status'] !== 'EN_ATTENTE') {
                throw new ValidationException(['payment' => 'Seul un paiement en attente peut être annulé ; un paiement confirmé se rembourse.']);
            }
            $this->db->update('payments', ['status' => 'ANNULE'], ['id' => $p['id']]);
            $this->audit->log('payment.cancelled', $actor->id, 'payment', $uuid, null, null, (int) $p['antenne_id'], $request);
        });
    }

    /** Affecte (tout ou partie d')un paiement confirmé à une facture du même payeur. Verrous : paiement puis facture. */
    public function allocate(Actor $actor, string $paymentUuid, string $invoiceUuid, string $amountRaw, Request $request): void
    {
        if (!$actor->can('payments.receive')) {
            throw HttpException::forbidden();
        }
        $amount = Money::parse($amountRaw);
        if ($amount === null || $amount <= 0) {
            throw new ValidationException(['amount' => 'Montant : entier positif en FCFA.']);
        }
        $this->db->transaction(function () use ($actor, $paymentUuid, $invoiceUuid, $amount, $request): void {
            $p = $this->find($actor, $paymentUuid, true);
            $inv = $this->db->one('SELECT * FROM invoices WHERE uuid = ? FOR UPDATE', [$invoiceUuid]);
            if ($inv === null || !$actor->scope->allows((int) $inv['antenne_id'])) {
                throw HttpException::notFound();
            }
            if ($p['status'] !== 'CONFIRME') {
                throw new ValidationException(['payment' => 'Seul un paiement confirmé peut être affecté.']);
            }
            if ($inv['status'] !== 'EMISE' || $inv['kind'] !== 'FACTURE' || (int) $inv['payer_id'] !== (int) $p['payer_id']) {
                throw new ValidationException(['invoice' => 'Facture invalide : elle doit être émise et du même payeur.']);
            }
            $free = (int) $p['amount'] - (int) $p['allocated_total'] - (int) $p['refunded_total'] - $this->pendingRefunds((int) $p['id']);
            $balance = (int) $inv['total'] - (int) $inv['paid_total'] - (int) $inv['credited_total'];
            if ($amount > $free) {
                throw new ValidationException(['amount' => 'Montant supérieur au solde disponible du paiement (' . Money::format(max(0, $free)) . ').']);
            }
            if ($amount > $balance) {
                throw new ValidationException(['amount' => 'Montant supérieur au solde de la facture (' . Money::format($balance) . ').']);
            }
            $this->db->insert('payment_allocations', ['payment_id' => $p['id'], 'invoice_id' => $inv['id'], 'amount' => $amount, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->db->update('payments', ['allocated_total' => (int) $p['allocated_total'] + $amount], ['id' => $p['id']]);
            $this->db->update('invoices', ['paid_total' => (int) $inv['paid_total'] + $amount, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $inv['id']]);
            $this->audit->log('payment.allocated', $actor->id, 'payment', $paymentUuid, null, ['invoice' => $inv['number'], 'amount' => $amount], (int) $p['antenne_id'], $request);
        });
    }

    private function pendingRefunds(int $paymentId, int $exceptId = 0): int
    {
        return (int) $this->db->value("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE payment_id = ? AND status = 'DEMANDE' AND id <> ?", [$paymentId, $exceptId]);
    }

    // ---------- remboursements ----------

    /** @param array<string,mixed> $in @return string uuid */
    public function requestRefund(Actor $actor, string $paymentUuid, array $in, Request $request): string
    {
        if (!$actor->can('payments.refund.request')) {
            throw HttpException::forbidden();
        }
        $key = $this->key($in);
        if ($key !== null && ($ex = $this->db->one('SELECT uuid FROM refunds WHERE idempotency_key = ?', [$key])) !== null) {
            return $ex['uuid'];
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        $reason = trim((string) ($in['reason'] ?? ''));
        if ($amount === null || $amount <= 0) {
            throw new ValidationException(['amount' => 'Montant : entier positif en FCFA.']);
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif obligatoire (5 à 255 caractères).']);
        }
        return $this->db->transaction(function () use ($actor, $paymentUuid, $amount, $reason, $key, $request): string {
            $p = $this->find($actor, $paymentUuid, true);
            if ($p['status'] !== 'CONFIRME') {
                throw new ValidationException(['payment' => 'Seul un paiement confirmé se rembourse.']);
            }
            $free = (int) $p['amount'] - (int) $p['allocated_total'] - (int) $p['refunded_total'] - $this->pendingRefunds((int) $p['id']);
            if ($amount > $free) {
                throw new ValidationException(['amount' => 'Le remboursement ne porte que sur la part non affectée à une facture (' . Money::format(max(0, $free)) . ' disponibles).']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('refunds', ['uuid' => $uuid, 'payment_id' => $p['id'], 'amount' => $amount, 'reason' => $reason, 'status' => 'DEMANDE', 'requested_by' => $actor->id, 'idempotency_key' => $key, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('refund.requested', $actor->id, 'refund', $uuid, null, ['amount' => $amount], (int) $p['antenne_id'], $request);
            return $uuid;
        });
    }

    /** @return list<array<string,mixed>> demandes en attente dans le périmètre */
    public function pendingRefundList(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('p.antenne_id');
        return $this->db->all(
            "SELECT r.*, p.receipt_no, p.uuid AS payment_uuid, y.name AS payer_name, u.display_name AS requester FROM refunds r JOIN payments p ON p.id = r.payment_id JOIN payers y ON y.id = p.payer_id JOIN users u ON u.id = r.requested_by
             WHERE r.status = 'DEMANDE' AND $cond ORDER BY r.id LIMIT 100",
            $p
        );
    }

    /** Décision d'un remboursement : approbateur distinct du demandeur ; versement = sortie de trésorerie + écriture. */
    public function decideRefund(Actor $actor, string $refundUuid, bool $approve, Request $request): void
    {
        if (!$actor->can('payments.refund.approve')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $refundUuid, $approve, $request): void {
            $r = $this->db->one('SELECT * FROM refunds WHERE uuid = ? FOR UPDATE', [$refundUuid]) ?? throw HttpException::notFound();
            $p = $this->db->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$r['payment_id']]);
            if ($p === null || !$actor->scope->allows((int) $p['antenne_id'])) {
                throw HttpException::notFound();
            }
            if ((int) $r['requested_by'] === $actor->id) {
                throw HttpException::forbidden(); // quatre yeux
            }
            if ($r['status'] !== 'DEMANDE') {
                throw new ValidationException(['refund' => 'Demande déjà traitée.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            if (!$approve) {
                $this->db->update('refunds', ['status' => 'REFUSE', 'decided_by' => $actor->id, 'decided_at' => $now], ['id' => $r['id']]);
                $this->audit->log('refund.refused', $actor->id, 'refund', $refundUuid, null, null, (int) $p['antenne_id'], $request);
                return;
            }
            $amount = (int) $r['amount'];
            $free = (int) $p['amount'] - (int) $p['allocated_total'] - (int) $p['refunded_total'] - $this->pendingRefunds((int) $p['id'], (int) $r['id']);
            if ($amount > $free) {
                throw new ValidationException(['refund' => 'La part non affectée du paiement a changé : montant désormais indisponible.']);
            }
            $fa = $this->db->one('SELECT f.*, a.code AS acc_code FROM financial_accounts f JOIN accounts a ON a.id = f.account_id WHERE f.id = ? FOR UPDATE', [$p['financial_account_id']]);
            if ((int) $fa['balance'] < $amount) {
                throw new ValidationException(['refund' => 'Solde du compte « ' . $fa['name'] . ' » insuffisant pour ce remboursement.']);
            }
            $e = $this->acct->post(self::ACCOUNT_TYPES[$fa['type']][2], gmdate('Y-m-d'), 'Remboursement du paiement ' . $p['receipt_no'], (int) $p['antenne_id'], 'REFUND', $r['uuid'], [
                ['account' => '411', 'debit' => $amount, 'label' => 'Remboursement ' . $p['receipt_no']],
                ['account' => $fa['acc_code'], 'credit' => $amount, 'label' => 'Remboursement ' . $p['receipt_no']],
            ], $actor->id);
            $balance = (int) $fa['balance'] - $amount;
            $this->db->update('financial_accounts', ['balance' => $balance], ['id' => $fa['id']]);
            $this->db->insert('financial_transactions', ['financial_account_id' => $fa['id'], 'direction' => 'OUT', 'amount' => $amount, 'occurred_at' => $now, 'source_type' => 'REFUND', 'source_id' => $r['uuid'], 'balance_after' => $balance]);
            $this->db->update('payments', ['refunded_total' => (int) $p['refunded_total'] + $amount], ['id' => $p['id']]);
            $this->db->update('refunds', ['status' => 'PAYE', 'decided_by' => $actor->id, 'decided_at' => $now, 'journal_entry_id' => $e['id']], ['id' => $r['id']]);
            $this->audit->log('refund.paid', $actor->id, 'refund', $refundUuid, null, ['amount' => $amount, 'payment' => $p['receipt_no']], (int) $p['antenne_id'], $request);
        });
    }
}
