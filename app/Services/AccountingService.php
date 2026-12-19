<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Comptabilité en partie double. Les écritures sont créées validées et IMMUABLES (triggers + politique) ;
 * la correction passe par la contrepassation. Débit = crédit toujours. Montants entiers (XOF).
 */
final class AccountingService
{
    public function __construct(private readonly Database $db, private readonly SequenceService $seq, private readonly AuditLogger $audit)
    {
    }

    public function referentialValidated(): bool
    {
        return (string) $this->db->value("SELECT setting_value FROM settings WHERE antenne_id IS NULL AND setting_key = 'accounting.referential_validated'") === '1';
    }

    // ---------- exercices et périodes ----------

    public function openFiscalYear(Actor $actor, int $year, Request $request): string
    {
        if (!$actor->can('acct.manage')) {
            throw HttpException::forbidden();
        }
        if ($year < 2000 || $year > 2100) {
            throw new ValidationException(['year' => 'Année invalide.']);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM accounting_fiscal_years WHERE label = ?', [(string) $year]) > 0) {
            throw new ValidationException(['year' => 'Cet exercice existe déjà.']);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $year, $uuid, $request): void {
            $fy = $this->db->insert('accounting_fiscal_years', ['uuid' => $uuid, 'label' => (string) $year, 'start_date' => "$year-01-01", 'end_date' => "$year-12-31", 'status' => 'OUVERT', 'created_at' => gmdate('Y-m-d H:i:s')]);
            for ($m = 1; $m <= 12; $m++) {
                $start = sprintf('%d-%02d-01', $year, $m);
                $this->db->insert('accounting_periods', ['fiscal_year_id' => $fy, 'month' => $m, 'start_date' => $start, 'end_date' => date('Y-m-t', strtotime($start)), 'status' => 'OUVERTE']);
            }
            $this->audit->log('acct.fiscal_year_opened', $actor->id, 'fiscal_year', $uuid, null, ['year' => $year], null, $request);
        });
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function periods(): array
    {
        return $this->db->all(
            'SELECT p.*, f.label AS fy FROM accounting_periods p JOIN accounting_fiscal_years f ON f.id = p.fiscal_year_id ORDER BY p.start_date DESC LIMIT 60'
        );
    }

    /** @return array<string,mixed> */
    private function openPeriodFor(string $date): array
    {
        $p = $this->db->one('SELECT p.*, f.status AS fy_status FROM accounting_periods p JOIN accounting_fiscal_years f ON f.id = p.fiscal_year_id WHERE p.start_date <= ? AND p.end_date >= ?', [$date, $date]);
        if ($p === null) {
            throw new ValidationException(['date' => "Aucun exercice comptable n'est ouvert pour le $date."]);
        }
        if ($p['status'] !== 'OUVERTE' || $p['fy_status'] !== 'OUVERT') {
            throw new ValidationException(['date' => "La période comptable du $date est clôturée."]);
        }
        return $p;
    }

    public function closePeriod(Actor $actor, int $periodId, Request $request): void
    {
        if (!$actor->can('acct.close')) {
            throw HttpException::forbidden();
        }
        if (!$this->referentialValidated()) {
            throw new ValidationException(['period' => 'Clôture refusée : le référentiel comptable n\'a pas été validé par un expert-comptable.']);
        }
        $this->db->transaction(function () use ($actor, $periodId, $request): void {
            $p = $this->db->one('SELECT * FROM accounting_periods WHERE id = ? FOR UPDATE', [$periodId]) ?? throw HttpException::notFound();
            if ($p['status'] !== 'OUVERTE') {
                throw new ValidationException(['period' => 'Période déjà clôturée.']);
            }
            $this->db->update('accounting_periods', ['status' => 'CLOTUREE', 'closed_by' => $actor->id, 'closed_at' => gmdate('Y-m-d H:i:s')], ['id' => $periodId]);
            $this->audit->log('acct.period_closed', $actor->id, 'accounting_period', (string) $periodId, null, ['start' => $p['start_date']], null, $request);
        });
    }

    // ---------- comptabilisation ----------

    /**
     * Crée une écriture validée. À appeler dans la transaction de l'événement source (décision D3).
     * @param list<array{account:string,debit?:int,credit?:int,label?:string}> $lines
     * @return array{id:int,uuid:string,entry_no:int}
     */
    public function post(string $journalCode, string $date, string $label, ?int $antenneId, string $sourceType, ?string $sourceId, array $lines, ?int $userId, ?int $reversalOf = null, bool $manualOnly = false): array
    {
        $label = mb_substr(trim($label), 0, 200);
        if ($label === '' || count($lines) < 2 || count($lines) > 200) {
            throw new ValidationException(['lines' => 'Une écriture comporte un libellé et au moins deux lignes.']);
        }
        $debit = 0;
        $credit = 0;
        $norm = [];
        foreach ($lines as $i => $l) {
            $d = (int) ($l['debit'] ?? 0);
            $c = (int) ($l['credit'] ?? 0);
            if ($d < 0 || $c < 0 || (($d > 0) === ($c > 0))) {
                throw new ValidationException(['lines' => 'Ligne ' . ($i + 1) . ' : renseignez soit un débit, soit un crédit (montant entier positif).']);
            }
            $acc = $this->db->one('SELECT id, is_active, allow_manual_posting FROM accounts WHERE code = ?', [(string) $l['account']]);
            if ($acc === null || (int) $acc['is_active'] !== 1) {
                throw new ValidationException(['lines' => 'Ligne ' . ($i + 1) . ' : compte inconnu ou inactif.']);
            }
            if ($manualOnly && (int) $acc['allow_manual_posting'] !== 1) {
                throw new ValidationException(['lines' => 'Ligne ' . ($i + 1) . ' : le compte ' . $l['account'] . ' ne peut être mouvementé que par comptabilisation automatique.']);
            }
            $debit += $d;
            $credit += $c;
            $norm[] = ['account_id' => (int) $acc['id'], 'debit' => $d, 'credit' => $c, 'label' => isset($l['label']) ? mb_substr((string) $l['label'], 0, 200) : null];
        }
        if ($debit !== $credit || $debit <= 0) {
            throw new ValidationException(['lines' => "Écriture déséquilibrée : débit $debit, crédit $credit."]);
        }
        $journal = $this->db->one('SELECT id FROM journals WHERE code = ?', [$journalCode]) ?? throw new ValidationException(['journal' => 'Journal inconnu.']);
        $period = $this->openPeriodFor($date);
        $fy = $this->db->one('SELECT id, label FROM accounting_fiscal_years WHERE id = ?', [$period['fiscal_year_id']]);
        $no = $this->seq->next('JE-' . $journalCode, (int) $fy['label']);
        $uuid = Uuid::v4();
        $eid = $this->db->insert('journal_entries', [
            'uuid' => $uuid, 'journal_id' => $journal['id'], 'fiscal_year_id' => $fy['id'], 'period_id' => $period['id'], 'entry_no' => $no, 'entry_date' => $date,
            'label' => $label, 'antenne_id' => $antenneId, 'source_type' => $sourceType, 'source_id' => $sourceId, 'reversal_of_id' => $reversalOf,
            'total_debit' => $debit, 'total_credit' => $credit, 'created_by' => $userId, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        foreach ($norm as $n => $l) {
            $this->db->insert('journal_entry_lines', ['entry_id' => $eid, 'line_no' => $n + 1, 'account_id' => $l['account_id'], 'debit' => $l['debit'], 'credit' => $l['credit'], 'label' => $l['label']]);
        }
        return ['id' => $eid, 'uuid' => $uuid, 'entry_no' => $no];
    }

    /** Écriture manuelle (OD). @param array<string,mixed> $in */
    public function manualEntry(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('acct.post_manual')) {
            throw HttpException::forbidden();
        }
        $date = $this->date((string) ($in['entry_date'] ?? ''));
        if ($date === null) {
            throw new ValidationException(['entry_date' => 'Date invalide.']);
        }
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $lines = [];
        foreach ((array) ($in['lines'] ?? []) as $l) {
            if (!is_array($l) || (trim((string) ($l['account'] ?? '')) === '' && trim((string) ($l['debit'] ?? '')) === '' && trim((string) ($l['credit'] ?? '')) === '')) {
                continue;
            }
            $d = trim((string) ($l['debit'] ?? '')) === '' ? 0 : \App\Core\Money::parse((string) $l['debit']);
            $c = trim((string) ($l['credit'] ?? '')) === '' ? 0 : \App\Core\Money::parse((string) $l['credit']);
            if ($d === null || $c === null) {
                throw new ValidationException(['lines' => 'Montants : entiers positifs uniquement (pas de décimales).']);
            }
            $lines[] = ['account' => trim((string) $l['account']), 'debit' => $d, 'credit' => $c, 'label' => (string) ($l['label'] ?? '')];
        }
        return $this->db->transaction(function () use ($actor, $date, $antenne, $lines, $in, $request): string {
            $e = $this->post('OD', $date, (string) ($in['label'] ?? ''), (int) $antenne['id'], 'MANUAL', null, $lines, $actor->id, null, true);
            $this->audit->log('acct.entry_posted', $actor->id, 'journal_entry', $e['uuid'], null, ['journal' => 'OD', 'no' => $e['entry_no']], (int) $antenne['id'], $request);
            return $e['uuid'];
        });
    }

    /** Contrepassation d'une écriture manuelle (les écritures automatiques se corrigent par avoir/remboursement). */
    public function reverse(Actor $actor, string $entryUuid, string $reason, Request $request): string
    {
        if (!$actor->can('acct.reverse')) {
            throw HttpException::forbidden();
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 150) {
            throw new ValidationException(['reason' => 'Motif obligatoire (5 à 150 caractères).']);
        }
        return $this->db->transaction(function () use ($actor, $entryUuid, $reason, $request): string {
            $e = $this->db->one('SELECT * FROM journal_entries WHERE uuid = ? FOR UPDATE', [$entryUuid]);
            if ($e === null || !$this->entryVisible($actor, $e)) {
                throw HttpException::notFound();
            }
            if ($e['source_type'] !== 'MANUAL') {
                throw new ValidationException(['entry' => 'Seules les écritures manuelles se contrepassent ; corrigez une facture par un avoir, un encaissement par un remboursement.']);
            }
            if ($this->db->one('SELECT id FROM journal_entries WHERE reversal_of_id = ?', [$e['id']]) !== null) {
                throw new ValidationException(['entry' => 'Cette écriture a déjà été contrepassée.']);
            }
            $lines = [];
            foreach ($this->db->all('SELECT l.*, a.code FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id WHERE l.entry_id = ? ORDER BY l.line_no', [$e['id']]) as $l) {
                $lines[] = ['account' => $l['code'], 'debit' => (int) $l['credit'], 'credit' => (int) $l['debit'], 'label' => 'Contrepassation'];
            }
            $j = $this->db->value('SELECT code FROM journals WHERE id = ?', [$e['journal_id']]);
            $new = $this->post((string) $j, gmdate('Y-m-d'), 'Contrepassation n°' . $e['entry_no'] . ' : ' . $reason, $e['antenne_id'] === null ? null : (int) $e['antenne_id'], 'REVERSAL', $e['uuid'], $lines, $actor->id, (int) $e['id']);
            $this->audit->log('acct.entry_reversed', $actor->id, 'journal_entry', $e['uuid'], null, ['reversal' => $new['uuid'], 'reason' => $reason], $e['antenne_id'] === null ? null : (int) $e['antenne_id'], $request);
            return $new['uuid'];
        });
    }

    /** @param array<string,mixed> $e */
    private function entryVisible(Actor $actor, array $e): bool
    {
        return $actor->scope->isAll() || ($e['antenne_id'] !== null && $actor->scope->allows((int) $e['antenne_id']));
    }

    // ---------- consultation ----------

    /** @return list<array<string,mixed>> */
    public function entries(Actor $actor, string $from, string $to, int $limit = 200): array
    {
        [$cond, $p] = $this->scopeCond($actor);
        return $this->db->all(
            "SELECT e.*, j.code AS journal FROM journal_entries e JOIN journals j ON j.id = e.journal_id WHERE e.entry_date BETWEEN ? AND ? AND $cond ORDER BY e.entry_date DESC, e.id DESC LIMIT " . (int) $limit,
            array_merge([$from, $to], $p)
        );
    }

    /** @return array<string,mixed> */
    public function entry(Actor $actor, string $uuid): array
    {
        $e = $this->db->one('SELECT e.*, j.code AS journal FROM journal_entries e JOIN journals j ON j.id = e.journal_id WHERE e.uuid = ?', [$uuid]);
        if ($e === null || !$this->entryVisible($actor, $e)) {
            throw HttpException::notFound();
        }
        $e['lines'] = $this->db->all('SELECT l.*, a.code, a.label AS account_label FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id WHERE l.entry_id = ? ORDER BY l.line_no', [$e['id']]);
        $e['reversed_by'] = $this->db->value('SELECT uuid FROM journal_entries WHERE reversal_of_id = ?', [$e['id']]);
        return $e;
    }

    /** @return array{0:string,1:list<int>} */
    private function scopeCond(Actor $actor): array
    {
        if ($actor->scope->isAll()) {
            return ['1=1', []];
        }
        [$c, $p] = $actor->scope->sql('e.antenne_id');
        return [$c, $p];
    }

    /** @return list<array<string,mixed>> */
    public function accounts(): array
    {
        return $this->db->all('SELECT * FROM accounts ORDER BY code');
    }

    /** @return array{account:array<string,mixed>,rows:list<array<string,mixed>>,debit:int,credit:int} grand livre d'un compte avec solde progressif */
    public function ledger(Actor $actor, string $code, string $from, string $to): array
    {
        $acc = $this->db->one('SELECT * FROM accounts WHERE code = ?', [$code]) ?? throw HttpException::notFound();
        [$cond, $p] = $this->scopeCond($actor);
        $rows = $this->db->all(
            "SELECT e.uuid, e.entry_date, e.entry_no, j.code AS journal, e.label, l.debit, l.credit FROM journal_entry_lines l
             JOIN journal_entries e ON e.id = l.entry_id JOIN journals j ON j.id = e.journal_id
             WHERE l.account_id = ? AND e.entry_date BETWEEN ? AND ? AND $cond ORDER BY e.entry_date, e.id, l.line_no LIMIT 2000",
            array_merge([$acc['id'], $from, $to], $p)
        );
        $bal = 0;
        $td = 0;
        $tc = 0;
        foreach ($rows as &$r) {
            $bal += (int) $r['debit'] - (int) $r['credit'];
            $td += (int) $r['debit'];
            $tc += (int) $r['credit'];
            $r['balance'] = $bal;
        }
        return ['account' => $acc, 'rows' => $rows, 'debit' => $td, 'credit' => $tc];
    }

    /** @return array{rows:list<array<string,mixed>>,debit:int,credit:int} */
    public function trialBalance(Actor $actor, string $from, string $to): array
    {
        [$cond, $p] = $this->scopeCond($actor);
        $rows = $this->db->all(
            "SELECT a.code, a.label, SUM(l.debit) AS debit, SUM(l.credit) AS credit FROM journal_entry_lines l
             JOIN journal_entries e ON e.id = l.entry_id JOIN accounts a ON a.id = l.account_id
             WHERE e.entry_date BETWEEN ? AND ? AND $cond GROUP BY a.id, a.code, a.label ORDER BY a.code",
            array_merge([$from, $to], $p)
        );
        $td = 0;
        $tc = 0;
        foreach ($rows as &$r) {
            $r['debit'] = (int) $r['debit'];
            $r['credit'] = (int) $r['credit'];
            $r['solde'] = $r['debit'] - $r['credit'];
            $td += $r['debit'];
            $tc += $r['credit'];
        }
        return ['rows' => $rows, 'debit' => $td, 'credit' => $tc];
    }

    // ---------- vérification d'intégrité (bin/console accounting:verify) ----------

    /** @return list<string> anomalies (vide = cohérent) */
    public function verify(): array
    {
        $issues = [];
        foreach ($this->db->all(
            'SELECT e.id, e.entry_no, e.total_debit, e.total_credit, COALESCE(SUM(l.debit),0) AS d, COALESCE(SUM(l.credit),0) AS c, COUNT(l.id) AS n
             FROM journal_entries e LEFT JOIN journal_entry_lines l ON l.entry_id = e.id GROUP BY e.id, e.entry_no, e.total_debit, e.total_credit'
        ) as $r) {
            if ((int) $r['d'] !== (int) $r['c'] || (int) $r['d'] !== (int) $r['total_debit'] || (int) $r['c'] !== (int) $r['total_credit'] || (int) $r['n'] < 2) {
                $issues[] = "Écriture #{$r['id']} (n°{$r['entry_no']}) déséquilibrée ou incohérente avec ses lignes.";
            }
        }
        foreach ($this->db->all('SELECT journal_id, fiscal_year_id, MIN(entry_no) AS mn, MAX(entry_no) AS mx, COUNT(*) AS n FROM journal_entries GROUP BY journal_id, fiscal_year_id') as $r) {
            if ((int) $r['mn'] !== 1 || (int) $r['mx'] !== (int) $r['n']) {
                $issues[] = "Numérotation avec trou : journal {$r['journal_id']}, exercice {$r['fiscal_year_id']}.";
            }
        }
        foreach ($this->db->all('SELECT i.id, i.number, i.total, COALESCE(SUM(l.line_total),0) AS s FROM invoices i LEFT JOIN invoice_lines l ON l.invoice_id = i.id WHERE i.status = \'EMISE\' GROUP BY i.id, i.number, i.total') as $r) {
            if ((int) $r['s'] !== (int) $r['total']) {
                $issues[] = "Pièce {$r['number']} : total différent de la somme des lignes.";
            }
        }
        foreach ($this->db->all('SELECT i.id, i.number, i.paid_total, COALESCE(SUM(a.amount),0) AS s FROM invoices i LEFT JOIN payment_allocations a ON a.invoice_id = i.id GROUP BY i.id, i.number, i.paid_total HAVING s <> i.paid_total') as $r) {
            $issues[] = "Facture {$r['number']} : paid_total ≠ somme des affectations.";
        }
        foreach ($this->db->all('SELECT p.id, p.receipt_no, p.allocated_total, COALESCE(SUM(a.amount),0) AS s FROM payments p LEFT JOIN payment_allocations a ON a.payment_id = p.id GROUP BY p.id, p.receipt_no, p.allocated_total HAVING s <> p.allocated_total') as $r) {
            $issues[] = "Paiement {$r['receipt_no']} : allocated_total ≠ somme des affectations.";
        }
        foreach ($this->db->all('SELECT f.id, f.name, f.balance, COALESCE(SUM(CASE WHEN t.direction = \'IN\' THEN CAST(t.amount AS SIGNED) ELSE -CAST(t.amount AS SIGNED) END),0) AS s FROM financial_accounts f LEFT JOIN financial_transactions t ON t.financial_account_id = f.id GROUP BY f.id, f.name, f.balance HAVING s <> f.balance') as $r) {
            $issues[] = "Compte financier « {$r['name']} » : solde ≠ somme des mouvements.";
        }
        // Rapprochement : solde du compte clients (411) = factures émises − avoirs − encaissements confirmés + remboursements payés
        $ar = (int) $this->db->value("SELECT COALESCE(SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)),0) FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id WHERE a.code = '411'");
        $inv = (int) $this->db->value("SELECT COALESCE(SUM(CASE WHEN kind = 'FACTURE' THEN total ELSE -total END),0) FROM invoices WHERE status = 'EMISE'");
        $pay = (int) $this->db->value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'CONFIRME'");
        $ref = (int) $this->db->value("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE status = 'PAYE'");
        $manual411 = (int) $this->db->value("SELECT COALESCE(SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)),0) FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id JOIN journal_entries e ON e.id = l.entry_id WHERE a.code = '411' AND e.source_type IN ('MANUAL','REVERSAL')");
        if ($ar - $manual411 !== $inv - $pay + $ref) {
            $issues[] = 'Compte 411 : le grand livre ne correspond pas aux factures, avoirs, encaissements et remboursements.';
        }
        foreach ($this->db->all('SELECT e.id, e.paid_total, COALESCE(SUM(p.amount),0) AS s FROM expenses e LEFT JOIN expense_payments p ON p.expense_id = e.id GROUP BY e.id, e.paid_total HAVING s <> e.paid_total') as $r) {
            $issues[] = "Dépense #{$r['id']} : paid_total ≠ somme des décaissements.";
        }
        // Rapprochement : compte 401 = dépenses approuvées − décaissements (hors écritures manuelles)
        $ap = (int) $this->db->value("SELECT COALESCE(SUM(CAST(l.credit AS SIGNED) - CAST(l.debit AS SIGNED)),0) FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id JOIN journal_entries e ON e.id = l.entry_id WHERE a.code = '401' AND e.source_type NOT IN ('MANUAL','REVERSAL')");
        $exp = (int) $this->db->value("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status IN ('APPROUVEE','PAYEE')") - (int) $this->db->value('SELECT COALESCE(SUM(amount),0) FROM expense_payments');
        if ($ap !== $exp) {
            $issues[] = 'Compte 401 : le grand livre ne correspond pas aux dépenses approuvées et aux décaissements.';
        }
        foreach ($this->db->all('SELECT r.id, r.period FROM payroll_runs r LEFT JOIN payroll_lines l ON l.run_id = r.id GROUP BY r.id, r.period, r.total_gross, r.total_deductions, r.total_employer, r.total_net
             HAVING COALESCE(SUM(l.gross),0) <> r.total_gross OR COALESCE(SUM(l.deductions),0) <> r.total_deductions OR COALESCE(SUM(l.employer_charges),0) <> r.total_employer OR COALESCE(SUM(l.net),0) <> r.total_net') as $r) {
            $issues[] = "Paie {$r['period']} : totaux différents de la somme des lignes.";
        }
        // Rapprochement : comptes 421 (net dû) et 431 (organismes) = paies validées − paiements ; hors écritures manuelles
        foreach (['421' => ['net', 'total_net'], '431' => ['org', 'total_deductions + total_employer']] as $code => [$k, $col]) {
            $code = (string) $code;
            $led = (int) $this->db->value("SELECT COALESCE(SUM(CAST(l.credit AS SIGNED) - CAST(l.debit AS SIGNED)),0) FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id JOIN journal_entries e ON e.id = l.entry_id WHERE a.code = ? AND e.source_type IN ('PAYROLL','PAYROLL_PAY')", [$code]);
            $exp = (int) $this->db->value("SELECT COALESCE(SUM($col),0) FROM payroll_runs WHERE status IN ('VALIDE','PAYE')") - ($code === '421' ? (int) $this->db->value("SELECT COALESCE(SUM(total_net),0) FROM payroll_runs WHERE status = 'PAYE'") : 0);
            if ($led !== $exp) {
                $issues[] = "Compte $code : le grand livre ne correspond pas aux paies validées et payées.";
            }
        }
        $triggers = (int) $this->db->value("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\\_%\\_no\\_%'");
        if ($triggers < 12) {
            $issues[] = 'AVERTISSEMENT : les triggers d\'immuabilité sont absents (' . $triggers . '/12) ; l\'immuabilité repose alors sur l\'application seule.';
        }
        return $issues;
    }

    private function date(string $d): ?string
    {
        $o = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $o !== false && $o->format('Y-m-d') === $d ? $d : null;
    }
}
