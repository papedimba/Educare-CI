<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/** Transferts entre comptes financiers d'une même antenne et clôtures de caisse (comptage contre solde théorique). */
final class TreasuryService
{
    public function __construct(private readonly Database $db, private readonly AccountingService $acct, private readonly AuditLogger $audit)
    {
    }

    /** @param array<string,mixed> $in from, to, amount, reason, idempotency_key */
    public function transfer(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('treasury.transfer')) {
            throw HttpException::forbidden();
        }
        $k = trim((string) ($in['idempotency_key'] ?? ''));
        $key = $k !== '' && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $k) ? $k : null;
        if ($key !== null && ($ex = $this->db->one('SELECT uuid FROM financial_transfers WHERE idempotency_key = ?', [$key])) !== null) {
            return $ex['uuid'];
        }
        $amount = Money::parse((string) ($in['amount'] ?? ''));
        $reason = trim((string) ($in['reason'] ?? ''));
        $errors = [];
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = 'Montant : entier positif en FCFA.';
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            $errors['reason'] = 'Motif obligatoire (5 à 255 caractères).';
        }
        if (($in['from'] ?? '') === ($in['to'] ?? '')) {
            $errors['to'] = 'Les deux comptes doivent être différents.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->db->transaction(function () use ($actor, $in, $amount, $reason, $key, $request): string {
            // verrouillage dans l'ordre des identifiants pour éviter les interblocages
            $rows = $this->db->all('SELECT f.*, a.code AS acc_code FROM financial_accounts f JOIN accounts a ON a.id = f.account_id WHERE f.uuid IN (?, ?) AND f.is_active = 1 ORDER BY f.id FOR UPDATE', [(string) $in['from'], (string) $in['to']]);
            $by = [];
            foreach ($rows as $r) {
                $by[$r['uuid']] = $r;
            }
            if (count($by) !== 2) {
                throw new ValidationException(['from' => 'Compte financier introuvable.']);
            }
            $from = $by[(string) $in['from']];
            $to = $by[(string) $in['to']];
            if (!$actor->scope->allows((int) $from['antenne_id']) || (int) $from['antenne_id'] !== (int) $to['antenne_id']) {
                throw new ValidationException(['to' => 'Les deux comptes doivent appartenir à la même antenne, dans votre périmètre.']);
            }
            if ((int) $from['balance'] < $amount) {
                throw new ValidationException(['amount' => 'Solde du compte source insuffisant (' . Money::format((int) $from['balance']) . ').']);
            }
            $uuid = Uuid::v4();
            $e = $this->acct->post('OD', gmdate('Y-m-d'), 'Transfert : ' . $from['name'] . ' → ' . $to['name'], (int) $from['antenne_id'], 'TRANSFER', $uuid, [
                ['account' => $to['acc_code'], 'debit' => $amount, 'label' => $reason],
                ['account' => $from['acc_code'], 'credit' => $amount, 'label' => $reason],
            ], $actor->id);
            $now = gmdate('Y-m-d H:i:s');
            $fb = (int) $from['balance'] - $amount;
            $tb = (int) $to['balance'] + $amount;
            $this->db->update('financial_accounts', ['balance' => $fb], ['id' => $from['id']]);
            $this->db->update('financial_accounts', ['balance' => $tb], ['id' => $to['id']]);
            $this->db->insert('financial_transactions', ['financial_account_id' => $from['id'], 'direction' => 'OUT', 'amount' => $amount, 'occurred_at' => $now, 'source_type' => 'TRANSFER_OUT', 'source_id' => $uuid, 'balance_after' => $fb]);
            $this->db->insert('financial_transactions', ['financial_account_id' => $to['id'], 'direction' => 'IN', 'amount' => $amount, 'occurred_at' => $now, 'source_type' => 'TRANSFER_IN', 'source_id' => $uuid, 'balance_after' => $tb]);
            $this->db->insert('financial_transfers', ['uuid' => $uuid, 'from_account_id' => $from['id'], 'to_account_id' => $to['id'], 'amount' => $amount, 'reason' => $reason, 'created_by' => $actor->id, 'created_at' => $now, 'journal_entry_id' => $e['id'], 'idempotency_key' => $key]);
            $this->audit->log('treasury.transfer', $actor->id, 'financial_transfer', $uuid, null, ['amount' => $amount], (int) $from['antenne_id'], $request);
            return $uuid;
        });
    }

    /** @return list<array<string,mixed>> */
    public function transfers(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('f.antenne_id');
        return $this->db->all(
            "SELECT t.*, f.name AS from_name, g.name AS to_name FROM financial_transfers t JOIN financial_accounts f ON f.id = t.from_account_id JOIN financial_accounts g ON g.id = t.to_account_id WHERE $cond ORDER BY t.id DESC LIMIT 100",
            $p
        );
    }

    /** Clôture du jour : le comptage est comparé au solde théorique ; un écart exige une explication. @param array<string,mixed> $in account, counted, note */
    public function closeCash(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('cash.close')) {
            throw HttpException::forbidden();
        }
        $counted = Money::parse((string) ($in['counted'] ?? ''));
        if ($counted === null) {
            throw new ValidationException(['counted' => 'Montant compté : entier positif ou nul en FCFA.']);
        }
        $note = trim((string) ($in['note'] ?? ''));
        return $this->db->transaction(function () use ($actor, $in, $counted, $note, $request): string {
            $fa = $this->db->one("SELECT * FROM financial_accounts WHERE uuid = ? AND type = 'CAISSE' AND is_active = 1 FOR UPDATE", [(string) ($in['account'] ?? '')]);
            if ($fa === null || !$actor->scope->allows((int) $fa['antenne_id'])) {
                throw new ValidationException(['account' => 'Caisse introuvable.']);
            }
            $today = gmdate('Y-m-d');
            if ($this->db->one('SELECT id FROM cash_closings WHERE financial_account_id = ? AND closing_date = ?', [$fa['id'], $today]) !== null) {
                throw new ValidationException(['account' => 'Cette caisse est déjà clôturée aujourd\'hui.']);
            }
            $expected = (int) $fa['balance'];
            $diff = $counted - $expected;
            if ($diff !== 0 && (mb_strlen($note) < 5 || mb_strlen($note) > 255)) {
                throw new ValidationException(['note' => 'Le comptage ne correspond pas au solde attendu : vérifiez-le ou saisissez une explication (5 à 255 caractères). Le solde théorique n\'est pas communiqué avant la clôture.']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('cash_closings', ['uuid' => $uuid, 'financial_account_id' => $fa['id'], 'closing_date' => $today, 'expected_balance' => $expected, 'counted_amount' => $counted, 'difference' => $diff, 'note' => $note === '' ? null : $note, 'closed_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('cash.closed', $actor->id, 'cash_closing', $uuid, null, ['difference' => $diff], (int) $fa['antenne_id'], $request);
            return $uuid;
        });
    }

    /** @return list<array<string,mixed>> */
    public function closings(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('f.antenne_id');
        return $this->db->all("SELECT c.*, f.name AS account_name, u.display_name AS closer FROM cash_closings c JOIN financial_accounts f ON f.id = c.financial_account_id JOIN users u ON u.id = c.closed_by WHERE $cond ORDER BY c.id DESC LIMIT 100", $p);
    }
}
