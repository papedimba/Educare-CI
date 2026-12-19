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
 * Fournisseurs et dépenses. Une dépense = facture fournisseur : saisie (DEMANDEE) → approbation par une autre personne
 * (comptabilisée charge / 401) → décaissement(s) depuis un compte financier (401 / trésorerie). Jamais de solde négatif.
 */
final class ExpenseService
{
    public const CATEGORIES = ['FOURNITURES' => ['Fournitures consommables', '604'], 'AUTRES_ACHATS' => ['Autres achats', '605'], 'LOCATION' => ['Loyers et charges', '622']];
    public const STATUSES = ['DEMANDEE' => 'À approuver', 'APPROUVEE' => 'À payer', 'PAYEE' => 'Payée', 'REFUSEE' => 'Refusée'];

    public function __construct(
        private readonly Database $db,
        private readonly SequenceService $seq,
        private readonly AccountingService $acct,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string,mixed> $in */
    private function key(array $in): ?string
    {
        $k = trim((string) ($in['idempotency_key'] ?? ''));
        return $k !== '' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k) ? $k : null;
    }

    /** @return array<string,mixed> */
    private function antenne(Actor $actor, string $uuid): array
    {
        $a = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [$uuid]);
        if ($a === null || !$actor->scope->allows((int) $a['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        return $a;
    }

    // ---------- fournisseurs ----------

    /** @param array<string,mixed> $in */
    public function createSupplier(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('suppliers.manage')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->antenne($actor, (string) ($in['antenne'] ?? ''));
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 160) {
            throw new ValidationException(['name' => 'Nom obligatoire (160 caractères maximum).']);
        }
        if ($this->db->one('SELECT id FROM suppliers WHERE antenne_id = ? AND name = ?', [$antenne['id'], $name]) !== null) {
            throw new ValidationException(['name' => 'Ce fournisseur existe déjà dans cette antenne.']);
        }
        $contact = mb_substr(trim((string) ($in['contact'] ?? '')), 0, 160);
        $uuid = Uuid::v4();
        $this->db->insert('suppliers', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'name' => $name, 'contact' => $contact === '' ? null : $contact, 'is_active' => 1, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('supplier.created', $actor->id, 'supplier', $uuid, null, null, (int) $antenne['id'], $request);
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function suppliers(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('s.antenne_id');
        return $this->db->all("SELECT s.*, a.name AS antenne_name FROM suppliers s JOIN antennes a ON a.id = s.antenne_id WHERE s.is_active = 1 AND $cond ORDER BY s.name LIMIT 500", $p);
    }

    // ---------- dépenses ----------

    /** @param array<string,mixed> $in @return string uuid */
    public function request(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('expenses.create')) {
            throw HttpException::forbidden();
        }
        $key = $this->key($in);
        if ($key !== null && ($ex = $this->db->one('SELECT uuid, requested_by FROM expenses WHERE idempotency_key = ?', [$key])) !== null) {
            if ((int) $ex['requested_by'] !== $actor->id) {
                throw new ValidationException(['key' => 'Clé de requête déjà utilisée.']);
            }
            return $ex['uuid'];
        }
        $errors = [];
        $sup = $this->db->one('SELECT * FROM suppliers WHERE uuid = ? AND is_active = 1', [(string) ($in['supplier'] ?? '')]);
        if ($sup === null || !$actor->scope->allows((int) $sup['antenne_id'])) {
            throw new ValidationException(['supplier' => 'Fournisseur introuvable.']);
        }
        $cat = (string) ($in['category'] ?? '');
        if (!isset(self::CATEGORIES[$cat])) {
            $errors['category'] = 'Catégorie invalide.';
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = 'Montant : entier positif en FCFA, sans décimales.';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['expense_date'] ?? ''));
        if ($date === false || $date->format('Y-m-d') !== (string) $in['expense_date'] || $date->format('Y-m-d') > gmdate('Y-m-d')) {
            $errors['expense_date'] = 'Date invalide (pas de date future).';
        }
        $desc = trim((string) ($in['description'] ?? ''));
        if (mb_strlen($desc) < 3 || mb_strlen($desc) > 255) {
            $errors['description'] = 'Description obligatoire (3 à 255 caractères).';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 80);
        $uuid = Uuid::v4();
        $this->db->insert('expenses', [
            'uuid' => $uuid, 'antenne_id' => $sup['antenne_id'], 'supplier_id' => $sup['id'], 'category' => $cat, 'reference' => $ref === '' ? null : $ref, 'expense_date' => $date->format('Y-m-d'),
            'description' => $desc, 'amount' => $amount, 'status' => 'DEMANDEE', 'requested_by' => $actor->id, 'idempotency_key' => $key, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('expense.requested', $actor->id, 'expense', $uuid, null, ['amount' => $amount, 'category' => $cat], (int) $sup['antenne_id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function find(Actor $actor, string $uuid, bool $lock = false): array
    {
        $e = $this->db->one(
            'SELECT e.*, s.name AS supplier_name, a.name AS antenne_name, u.display_name AS requester FROM expenses e JOIN suppliers s ON s.id = e.supplier_id JOIN antennes a ON a.id = e.antenne_id JOIN users u ON u.id = e.requested_by WHERE e.uuid = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$uuid]
        );
        if ($e === null || !$actor->scope->allows((int) $e['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $e;
    }

    /** @return array<string,mixed> */
    public function show(Actor $actor, string $uuid): array
    {
        $e = $this->find($actor, $uuid);
        $e['balance'] = (int) $e['amount'] - (int) $e['paid_total'];
        $e['payments'] = $this->db->all('SELECT p.uuid, p.amount, p.paid_at, f.name AS account_name FROM expense_payments p JOIN financial_accounts f ON f.id = p.financial_account_id WHERE p.expense_id = ? ORDER BY p.id', [$e['id']]);
        $e['accounts'] = $this->db->all('SELECT uuid, name, balance FROM financial_accounts WHERE antenne_id = ? AND is_active = 1 ORDER BY name', [$e['antenne_id']]);
        return $e;
    }

    /** @return list<array<string,mixed>> */
    public function list(Actor $actor, string $status): array
    {
        [$cond, $p] = $actor->scope->sql('e.antenne_id');
        $sql = "SELECT e.*, s.name AS supplier_name FROM expenses e JOIN suppliers s ON s.id = e.supplier_id WHERE $cond";
        if (isset(self::STATUSES[$status])) {
            $sql .= ' AND e.status = ?';
            $p[] = $status;
        }
        return $this->db->all($sql . ' ORDER BY e.id DESC LIMIT 200', $p);
    }

    /** Approbation (comptabilisée) ou refus (motivé) par une personne autre que le demandeur. */
    public function decide(Actor $actor, string $uuid, bool $approve, string $reason, Request $request): void
    {
        if (!$actor->can('expenses.approve')) {
            throw HttpException::forbidden();
        }
        $reason = trim($reason);
        if (!$approve && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
            throw new ValidationException(['reason' => 'Motif de refus obligatoire (5 à 255 caractères).']);
        }
        $this->db->transaction(function () use ($actor, $uuid, $approve, $reason, $request): void {
            $e = $this->find($actor, $uuid, true);
            if ((int) $e['requested_by'] === $actor->id) {
                throw HttpException::forbidden(); // quatre yeux
            }
            if ($e['status'] !== 'DEMANDEE') {
                throw new ValidationException(['expense' => 'Dépense déjà traitée.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            if (!$approve) {
                $this->db->update('expenses', ['status' => 'REFUSEE', 'decided_by' => $actor->id, 'decided_at' => $now, 'refusal_reason' => $reason], ['id' => $e['id']]);
                $this->audit->log('expense.refused', $actor->id, 'expense', $uuid, null, null, (int) $e['antenne_id'], $request);
                return;
            }
            $amount = (int) $e['amount'];
            $entry = $this->acct->post('OD', gmdate('Y-m-d'), 'Dépense : ' . mb_substr((string) $e['description'], 0, 120), (int) $e['antenne_id'], 'EXPENSE', $uuid, [
                ['account' => self::CATEGORIES[$e['category']][1], 'debit' => $amount, 'label' => $e['supplier_name']],
                ['account' => '401', 'credit' => $amount, 'label' => $e['supplier_name']],
            ], $actor->id);
            $this->db->update('expenses', ['status' => 'APPROUVEE', 'decided_by' => $actor->id, 'decided_at' => $now, 'journal_entry_id' => $entry['id']], ['id' => $e['id']]);
            $this->audit->log('expense.approved', $actor->id, 'expense', $uuid, null, ['amount' => $amount], (int) $e['antenne_id'], $request);
        });
    }

    /** Décaissement (total ou partiel) d'une dépense approuvée. @param array<string,mixed> $in account, amount, idempotency_key */
    public function pay(Actor $actor, string $uuid, array $in, Request $request): void
    {
        if (!$actor->can('expenses.pay')) {
            throw HttpException::forbidden();
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        if ($amount === null || $amount <= 0) {
            throw new ValidationException(['amount' => 'Montant : entier positif en FCFA.']);
        }
        $key = $this->key($in);
        if ($key !== null && $this->db->one('SELECT id FROM expense_payments WHERE idempotency_key = ?', [$key]) !== null) {
            return; // double envoi : déjà enregistré
        }
        $this->db->transaction(function () use ($actor, $uuid, $in, $amount, $key, $request): void {
            $e = $this->find($actor, $uuid, true);
            if ($e['status'] !== 'APPROUVEE') {
                throw new ValidationException(['expense' => 'Seule une dépense approuvée et non soldée se décaisse.']);
            }
            $left = (int) $e['amount'] - (int) $e['paid_total'];
            if ($amount > $left) {
                throw new ValidationException(['amount' => 'Montant supérieur au reste à payer (' . Money::format($left) . ').']);
            }
            $fa = $this->db->one('SELECT f.*, a.code AS acc_code FROM financial_accounts f JOIN accounts a ON a.id = f.account_id WHERE f.uuid = ? AND f.is_active = 1 FOR UPDATE', [(string) ($in['account'] ?? '')]);
            if ($fa === null || (int) $fa['antenne_id'] !== (int) $e['antenne_id']) {
                throw new ValidationException(['account' => 'Compte financier invalide pour l\'antenne de la dépense.']);
            }
            if ((int) $fa['balance'] < $amount) {
                throw new ValidationException(['account' => 'Solde du compte « ' . $fa['name'] . ' » insuffisant (' . Money::format((int) $fa['balance']) . ').']);
            }
            $pu = Uuid::v4();
            $entry = $this->acct->post(PaymentService::ACCOUNT_TYPES[$fa['type']][2], gmdate('Y-m-d'), 'Décaissement : ' . mb_substr((string) $e['description'], 0, 120), (int) $e['antenne_id'], 'EXPENSE_PAY', $pu, [
                ['account' => '401', 'debit' => $amount, 'label' => $e['supplier_name']],
                ['account' => $fa['acc_code'], 'credit' => $amount, 'label' => $e['supplier_name']],
            ], $actor->id);
            $now = gmdate('Y-m-d H:i:s');
            $balance = (int) $fa['balance'] - $amount;
            $this->db->update('financial_accounts', ['balance' => $balance], ['id' => $fa['id']]);
            $this->db->insert('financial_transactions', ['financial_account_id' => $fa['id'], 'direction' => 'OUT', 'amount' => $amount, 'occurred_at' => $now, 'source_type' => 'EXPENSE_PAY', 'source_id' => $pu, 'balance_after' => $balance]);
            $this->db->insert('expense_payments', ['uuid' => $pu, 'expense_id' => $e['id'], 'financial_account_id' => $fa['id'], 'amount' => $amount, 'paid_by' => $actor->id, 'paid_at' => $now, 'journal_entry_id' => $entry['id'], 'idempotency_key' => $key]);
            $paid = (int) $e['paid_total'] + $amount;
            $this->db->update('expenses', ['paid_total' => $paid, 'status' => $paid === (int) $e['amount'] ? 'PAYEE' : 'APPROUVEE'], ['id' => $e['id']]);
            $this->audit->log('expense.paid', $actor->id, 'expense', $uuid, null, ['amount' => $amount], (int) $e['antenne_id'], $request);
        });
    }
}
