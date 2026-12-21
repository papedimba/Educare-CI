<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\AccountingService;
use App\Services\Actor;
use App\Services\BillingService;
use App\Services\ExpenseService;
use App\Services\FinanceReportService;
use App\Services\PaymentService;
use App\Services\TreasuryService;
use Tests\TestCase;

/** Phase 4b : fournisseurs, dépenses, transferts, clôtures de caisse, rapports. Données fictives. */
final class ExpensesTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $antA;
    private array $antB;
    private array $compta;
    private array $caisse;
    private array $dirA;
    private array $dirB;
    private ExpenseService $exp;
    private PaymentService $pay;
    private TreasuryService $tre;
    private AccountingService $acct;
    private BillingService $billing;
    private Request $req;
    private string $sup;
    private string $cash;
    private string $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antA = $this->makeAntenne('EX_A');
        $this->antB = $this->makeAntenne('EX_B');
        $this->compta = $this->makeUser('compta@ex.local', ['comptable'], ['EX_A'], self::MFA);
        $this->caisse = $this->makeUser('caisse@ex.local', ['caissier'], ['EX_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@ex.local', ['directeur_antenne'], ['EX_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@ex.local', ['directeur_antenne'], ['EX_B'], self::MFA);
        $dg = $this->makeUser('dg@ex.local', ['directeur_general'], ['ALL'], self::MFA);
        $c = $this->client()->app->c;
        $this->exp = $c->get(ExpenseService::class);
        $this->pay = $c->get(PaymentService::class);
        $this->tre = $c->get(TreasuryService::class);
        $this->acct = $c->get(AccountingService::class);
        $this->billing = $c->get(BillingService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
        $this->acct->openFiscalYear($this->actor($dg, ['acct.manage']), (int) gmdate('Y'), $this->req);
        $a = $this->actor($this->compta);
        $this->sup = $this->exp->createSupplier($a, ['antenne' => $this->antA['uuid'], 'name' => 'Fournisseur FICTIF'], $this->req);
        $this->cash = $this->pay->createAccount($a, ['antenne' => $this->antA['uuid'], 'type' => 'CAISSE', 'name' => 'Caisse ex'], $this->req);
        $this->bank = $this->pay->createAccount($a, ['antenne' => $this->antA['uuid'], 'type' => 'BANQUE', 'name' => 'Banque ex'], $this->req);
    }

    /** @param list<string> $extra */
    private function actor(array $u, array $extra = []): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], array_values(array_unique(array_merge($ac->permissionsFor((int) $u['id']), $extra))), $ac->scopeFor((int) $u['id']));
    }

    private function fund(int $amount): void
    {
        $payer = $this->billing->createPayer($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille ex'], $this->req);
        $this->pay->record($this->actor($this->caisse), ['payer' => $payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => (string) $amount], $this->req);
    }

    private function approved(int $amount = 50000): string
    {
        $e = $this->exp->request($this->actor($this->compta), ['supplier' => $this->sup, 'category' => 'FOURNITURES', 'amount' => (string) $amount, 'expense_date' => gmdate('Y-m-d'), 'description' => 'Papier et feutres'], $this->req);
        $this->exp->decide($this->actor($this->dirA), $e, true, '', $this->req);
        return $e;
    }

    private function fails(callable $fn, string $key = ''): void
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            if ($key !== '') {
                $this->assertArrayHasKey($key, $e->errors);
            }
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('ValidationException attendue');
    }

    public function testExpenseRequestValidationAndIdempotency(): void
    {
        $a = $this->actor($this->compta);
        $base = ['supplier' => $this->sup, 'category' => 'FOURNITURES', 'expense_date' => gmdate('Y-m-d'), 'description' => 'Cartouches'];
        foreach (['10.5', '-3', '0', 'abc'] as $bad) {
            $this->fails(fn () => $this->exp->request($a, $base + ['amount' => $bad], $this->req), 'amount');
        }
        $this->fails(fn () => $this->exp->request($a, ['expense_date' => gmdate('Y-m-d', strtotime('+2 days'))] + $base + ['amount' => '1000'], $this->req), 'expense_date');
        $in = $base + ['amount' => '1000', 'idempotency_key' => 'exp-key-000001'];
        $this->assertSame($this->exp->request($a, $in, $this->req), $this->exp->request($a, $in, $this->req));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM expenses WHERE idempotency_key = 'exp-key-000001'"));
    }

    public function testApprovalFourEyesScopeAndAccounting(): void
    {
        $e = $this->exp->request($this->actor($this->compta), ['supplier' => $this->sup, 'category' => 'LOCATION', 'amount' => '80000', 'expense_date' => gmdate('Y-m-d'), 'description' => 'Loyer du mois'], $this->req);
        try {
            $this->exp->decide($this->actor($this->compta, ['expenses.approve']), $e, true, '', $this->req);
            $this->fail('Quatre yeux non respectés');
        } catch (HttpException $x) {
            $this->assertSame(403, $x->status);
        }
        try {
            $this->exp->decide($this->actor($this->dirB), $e, true, '', $this->req);
            $this->fail('Périmètre non respecté');
        } catch (HttpException $x) {
            $this->assertSame(404, $x->status);
        }
        $this->exp->decide($this->actor($this->dirA), $e, true, '', $this->req);
        $row = $this->exp->show($this->actor($this->dirA), $e);
        $this->assertSame('APPROUVEE', $row['status']);
        $entry = $this->acct->entry($this->actor($this->compta, ['acct.view']), (string) $this->db->value('SELECT uuid FROM journal_entries WHERE id = ?', [$row['journal_entry_id']]));
        $this->assertSame(['622', '401'], array_column($entry['lines'], 'code'));
        $this->fails(fn () => $this->exp->decide($this->actor($this->dirA), $e, false, 'Déjà traitée', $this->req), 'expense');
        $this->assertSame([], $this->acct->verify());
    }

    public function testRefusalNeedsReasonAndCreatesNoEntry(): void
    {
        $e = $this->exp->request($this->actor($this->compta), ['supplier' => $this->sup, 'category' => 'AUTRES_ACHATS', 'amount' => '5000', 'expense_date' => gmdate('Y-m-d'), 'description' => 'Divers'], $this->req);
        $this->fails(fn () => $this->exp->decide($this->actor($this->dirA), $e, false, 'non', $this->req), 'reason');
        $this->exp->decide($this->actor($this->dirA), $e, false, 'Justificatif manquant', $this->req);
        $this->assertSame('REFUSEE', $this->exp->show($this->actor($this->dirA), $e)['status']);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM journal_entries WHERE source_type = 'EXPENSE'"));
        $this->fails(fn () => $this->exp->pay($this->actor($this->compta), $e, ['account' => $this->cash, 'amount' => '5000'], $this->req), 'expense');
    }

    public function testPartialThenFullPaymentAndLimits(): void
    {
        $e = $this->approved(50000);
        $c = $this->actor($this->compta);
        $this->fails(fn () => $this->exp->pay($c, $e, ['account' => $this->cash, 'amount' => '10000'], $this->req), 'account'); // caisse vide : jamais de solde négatif
        $this->fund(100000);
        $this->exp->pay($c, $e, ['account' => $this->cash, 'amount' => '20000', 'idempotency_key' => 'pay-exp-000001'], $this->req);
        $this->exp->pay($c, $e, ['account' => $this->cash, 'amount' => '20000', 'idempotency_key' => 'pay-exp-000001'], $this->req); // double envoi ignoré
        $this->assertSame(80000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
        $this->fails(fn () => $this->exp->pay($c, $e, ['account' => $this->cash, 'amount' => '30001'], $this->req), 'amount');
        $this->assertSame('APPROUVEE', $this->exp->show($c, $e)['status']);
        $this->fund(100000);
        $this->exp->pay($c, $e, ["account" => $this->cash, "amount" => "30000"], $this->req);
        $this->assertSame("PAYEE", $this->exp->show($c, $e)["status"]);
        $this->assertSame([], $this->acct->verify());
    }

    public function testPaymentFromBankNeedsBalanceAndCompletesExpense(): void
    {
        $e = $this->approved(30000);
        $c = $this->actor($this->compta);
        $this->fund(30000);
        $this->tre->transfer($c, ['from' => $this->cash, 'to' => $this->bank, 'amount' => '30000', 'reason' => 'Dépôt en banque'], $this->req);
        $this->exp->pay($c, $e, ['account' => $this->bank, 'amount' => '30000'], $this->req);
        $this->assertSame('PAYEE', $this->exp->show($c, $e)['status']);
        $this->assertSame(0, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->bank]));
        $this->assertSame([], $this->acct->verify());
    }

    public function testCannotPayFromAnotherAntenneAccount(): void
    {
        $e = $this->approved(1000);
        $other = $this->pay->createAccount($this->actor($this->makeUser('compta.b@ex.local', ['comptable'], ['EX_B'], self::MFA)), ['antenne' => $this->antB['uuid'], 'type' => 'CAISSE', 'name' => 'Caisse B'], $this->req);
        $this->fails(fn () => $this->exp->pay($this->actor($this->compta), $e, ['account' => $other, 'amount' => '1000'], $this->req), 'account');
    }

    public function testExpenseDatabaseGuards(): void
    {
        $e = $this->approved(10000);
        $id = (int) $this->db->value('SELECT id FROM expenses WHERE uuid = ?', [$e]);
        foreach (["UPDATE expenses SET decided_by = requested_by WHERE id = $id", "UPDATE expenses SET paid_total = amount + 1 WHERE id = $id"] as $sql) {
            try {
                $this->db->execute($sql);
                $this->fail("Accepté : $sql");
            } catch (\PDOException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->fund(10000);
        $this->exp->pay($this->actor($this->compta), $e, ['account' => $this->cash, 'amount' => '10000'], $this->req);
        $this->expectException(\PDOException::class);
        $this->db->execute('UPDATE expense_payments SET amount = amount + 1');
    }

    public function testTransferRules(): void
    {
        $c = $this->actor($this->compta);
        $this->fund(50000);
        $this->fails(fn () => $this->tre->transfer($c, ['from' => $this->cash, 'to' => $this->cash, 'amount' => '1000', 'reason' => 'Même compte'], $this->req), 'to');
        $this->fails(fn () => $this->tre->transfer($c, ['from' => $this->cash, 'to' => $this->bank, 'amount' => '50001', 'reason' => 'Trop élevé'], $this->req), 'amount');
        $this->fails(fn () => $this->tre->transfer($c, ['from' => $this->cash, 'to' => $this->bank, 'amount' => '10.5', 'reason' => 'Décimal'], $this->req), 'amount');
        $other = $this->pay->createAccount($this->actor($this->makeUser('compta.b@ex.local', ['comptable'], ['EX_B'], self::MFA)), ['antenne' => $this->antB['uuid'], 'type' => 'BANQUE', 'name' => 'Banque B'], $this->req);
        $this->fails(fn () => $this->tre->transfer($c, ['from' => $this->cash, 'to' => $other, 'amount' => '1000', 'reason' => 'Autre antenne'], $this->req), 'to');
        $in = ['from' => $this->cash, 'to' => $this->bank, 'amount' => '20000', 'reason' => 'Dépôt en banque', 'idempotency_key' => 'tr-key-0000001'];
        $this->assertSame($this->tre->transfer($c, $in, $this->req), $this->tre->transfer($c, $in, $this->req));
        $this->assertSame(30000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
        $this->assertSame(20000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->bank]));
        $this->assertSame([], $this->acct->verify());
        $this->expectException(HttpException::class);
        $this->tre->transfer($this->actor($this->caisse), $in, $this->req);
    }

    public function testCashClosingRules(): void
    {
        $this->fund(25000);
        $k = $this->actor($this->caisse);
        try {
            $this->tre->closeCash($k, ['account' => $this->cash, 'counted' => '24000'], $this->req); // écart sans explication
            $this->fail('Écart sans explication accepté');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors);
            $this->assertDoesNotMatchRegularExpression('/FCFA|25\s?000|1\s?000/u', $e->errors['note'], 'le message ne doit révéler ni solde ni écart');
        }
        $this->fails(fn () => $this->tre->closeCash($k, ['account' => $this->bank, 'counted' => '0'], $this->req), 'account'); // une banque n'est pas une caisse
        $this->tre->closeCash($k, ['account' => $this->cash, 'counted' => '24000', 'note' => 'Billet déchiré, à vérifier'], $this->req);
        $row = $this->tre->closings($k)[0];
        $this->assertSame(25000, (int) $row['expected_balance']);
        $this->assertSame(-1000, (int) $row['difference']);
        $this->fails(fn () => $this->tre->closeCash($k, ['account' => $this->cash, 'counted' => '25000'], $this->req), 'account'); // une seule clôture par jour
        $this->assertSame(25000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]), 'aucun écart passé automatiquement');
        $this->expectException(\PDOException::class);
        $this->db->execute('UPDATE cash_closings SET counted_amount = expected_balance');
    }

    public function testAgedReceivablesAndCsvInjectionGuard(): void
    {
        $a = $this->actor($this->compta);
        $svc = $this->billing->createService($a, ['code' => 'SCOL_EX', 'label' => 'Scolarité', 'category' => 'SCOLARITE'], $this->req);
        $payer = $this->billing->createPayer($a, ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => '=HYPERLINK("x")'], $this->req);
        $inv = $this->billing->createDraft($a, ['antenne' => $this->antA['uuid'], 'payer' => $payer, 'due_date' => gmdate('Y-m-d', strtotime('-45 days'))], $this->req);
        $this->billing->addLine($a, $inv, ['service' => $svc, 'unit_price' => '90000'], $this->req);
        $this->billing->issue($a, $inv, $this->req);
        $rep = $this->client()->app->c->get(FinanceReportService::class);
        $rows = $rep->aged($this->actor($this->dirA));
        $this->assertSame(90000, $rows[0]['b'][2]);
        $this->assertSame(90000, $rows[0]['total']);
        $this->assertSame('"\'=HYPERLINK(""x"")"', FinanceReportService::csvCell('=HYPERLINK("x")'));
        $this->assertSame('"1500"', FinanceReportService::csvCell(1500));
        $csv = $this->client()->loginAs($this->dirA)->get('/finance/reports/export/impayes');
        $this->assertSame(200, $csv->status);
        $this->assertStringContainsString('text/csv', $csv->headers['Content-Type']);
        $this->assertStringNotContainsString(';"=HYPERLINK', $csv->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'report.exported'"));
        $this->assertMatchesRegularExpression('/filename="educare-impayes-\d{4}-\d{2}-\d{2}\.csv"/', $csv->headers['Content-Disposition']);
        $lg = $this->client()->loginAs($this->compta)->get('/finance/accounting/ledger', ['account' => '411'])->body;
        $this->assertMatchesRegularExpression('/90\s?000\s?FCFA/u', strip_tags($lg), 'grand livre : montants formatés');
        $rep = $this->client()->loginAs($this->dirA)->get('/finance/reports')->body;
        foreach (['print-head', 'data-print', 'Document édité le'] as $n) {
            $this->assertStringContainsString($n, $rep, $n);
        }
    }

    public function testAccessAndWeb(): void
    {
        $has = fn (array $u, string $p): bool => $this->actor($u)->can($p);
        $this->assertTrue($has($this->compta, 'expenses.pay'));
        $this->assertFalse($has($this->compta, 'expenses.approve'));
        $this->assertTrue($has($this->dirA, 'expenses.approve'));
        $this->assertFalse($has($this->dirA, 'expenses.pay'));
        $this->assertFalse($has($this->dirA, 'expenses.create'));
        $this->assertTrue($has($this->caisse, 'cash.close'));
        $this->assertFalse($has($this->caisse, 'treasury.transfer'));
        $this->assertFalse($has($this->caisse, 'reports.finance'));
        $e = $this->approved(1000);
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get("/finance/expenses/$e")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/finance/expenses/$e")->status);
        $this->assertSame(403, $this->client()->loginAs($this->caisse)->get('/finance/expenses')->status);
        $this->assertSame(403, $this->client()->loginAs($this->caisse)->get('/finance/reports/export/impayes')->status);
        $c = $this->client()->loginAs($this->compta);
        $this->assertSame(419, $this->client()->loginAs($this->compta)->post('/finance/suppliers', ['antenne' => $this->antA['uuid'], 'name' => 'X'], false)->status);
        $this->assertSame(302, $c->post('/finance/suppliers', ['antenne' => $this->antA['uuid'], 'name' => '<script>alert(1)</script>'])->status);
        foreach (['/finance/suppliers', '/finance/expenses', "/finance/expenses/$e", '/finance/transfers', '/finance/reports'] as $path) {
            $body = $c->get($path)->body;
            $this->assertStringNotContainsString('<script>alert(1)', $body, $path);
            $this->assertStringNotContainsString(' style=', $body, $path);
            $this->assertStringNotContainsString('onclick=', $body, $path);
        }
        $this->assertStringContainsString('&lt;script&gt;', $c->get('/finance/suppliers')->body);
        $cc = $this->client()->loginAs($this->caisse)->get('/finance/cash-closings');
        $this->assertSame(200, $cc->status);
        $this->assertStringNotContainsString('Solde théorique :', $cc->body);
    }
}
