<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\AccountingService;
use App\Services\Actor;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Services\PayrollService;
use App\Services\SubscriptionService;
use Tests\TestCase;

/** Phase 4c : contrats, paie simplifiée, abonnements transport et restauration. Données fictives. */
final class HrOperationsTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $antA;
    private array $antB;
    private array $compta;
    private array $caisse;
    private array $dirA;
    private array $dirB;
    private array $teacher;
    private array $trans;
    private array $cater;
    private array $child;
    private PayrollService $pr;
    private SubscriptionService $sub;
    private BillingService $billing;
    private PaymentService $pay;
    private AccountingService $acct;
    private Request $req;
    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antA = $this->makeAntenne('HR_A');
        $this->antB = $this->makeAntenne('HR_B');
        $this->compta = $this->makeUser('compta@hr.local', ['comptable'], ['HR_A'], self::MFA);
        $this->caisse = $this->makeUser('caisse@hr.local', ['caissier'], ['HR_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@hr.local', ['directeur_antenne'], ['HR_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@hr.local', ['directeur_antenne'], ['HR_B'], self::MFA);
        $this->teacher = $this->makeUser('ens@hr.local', ['enseignant'], ['HR_A'], self::MFA);
        $this->trans = $this->makeUser('trans@hr.local', ['responsable_transport'], ['HR_A']);
        $this->cater = $this->makeUser('cantine@hr.local', ['responsable_restauration'], ['HR_A']);
        $dg = $this->makeUser('dg@hr.local', ['directeur_general'], ['ALL'], self::MFA);
        $c = $this->client()->app->c;
        $this->pr = $c->get(PayrollService::class);
        $this->sub = $c->get(SubscriptionService::class);
        $this->billing = $c->get(BillingService::class);
        $this->pay = $c->get(PaymentService::class);
        $this->acct = $c->get(AccountingService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
        $this->acct->openFiscalYear($this->actor($dg, ['acct.manage']), (int) gmdate('Y'), $this->req);
        $this->cash = $this->pay->createAccount($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'CAISSE', 'name' => 'Caisse hr'], $this->req);
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'EC-TST-HR1', 'last_name' => 'OMEGA', 'first_name' => 'Fictif', 'birth_date' => '2016-02-02', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $this->antA['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    /** @param list<string> $extra */
    private function actor(array $u, array $extra = []): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], array_values(array_unique(array_merge($ac->permissionsFor((int) $u['id']), $extra))), $ac->scopeFor((int) $u['id']));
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

    private function contract(array $user, string $salary = '300000', array $over = []): string
    {
        return $this->pr->createContract($this->actor($this->dirA), $over + ['user' => $user['uuid'], 'antenne' => $this->antA['uuid'], 'contract_type' => 'CDI', 'position' => 'Enseignant', 'base_salary' => $salary, 'start_date' => gmdate('Y-m-01', strtotime('-3 months'))], $this->req);
    }

    // ---------- contrats ----------

    public function testContractRulesAndHistory(): void
    {
        $d = $this->actor($this->dirA);
        $base = ['user' => $this->teacher['uuid'], 'antenne' => $this->antA['uuid'], 'contract_type' => 'CDI', 'position' => 'Enseignant', 'base_salary' => '300000', 'start_date' => '2026-01-01'];
        foreach (['0', '1000.5', '-5', 'abc'] as $bad) {
            $this->fails(fn () => $this->pr->createContract($d, ['base_salary' => $bad] + $base, $this->req), 'base_salary');
        }
        $this->fails(fn () => $this->pr->createContract($d, ['contract_type' => 'CDD'] + $base, $this->req), 'end_date');
        $this->fails(fn () => $this->pr->createContract($d, ['end_date' => '2025-01-01'] + $base, $this->req), 'end_date');
        $u = $this->contract($this->teacher);
        $this->fails(fn () => $this->contract($this->teacher), 'user'); // un seul contrat actif
        $this->pr->endContract($d, $u, gmdate('Y-m-d'), $this->req);
        $this->contract($this->teacher, '350000'); // nouveau contrat après fin : historique conservé
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM staff_contracts WHERE user_id = ?', [$this->teacher['id']]));
        $this->fails(fn () => $this->pr->endContract($d, $u, gmdate('Y-m-d'), $this->req), 'end_date');
    }

    public function testContractScopeAndSalaryNeverInAudit(): void
    {
        $this->contract($this->teacher, '412345');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'hr.%' AND (before_json LIKE '%412345%' OR after_json LIKE '%412345%')"));
        $this->fails(fn () => $this->pr->createContract($this->actor($this->dirB), ['user' => $this->teacher['uuid'], 'antenne' => $this->antA['uuid'], 'contract_type' => 'CDI', 'position' => 'X', 'base_salary' => '1000', 'start_date' => '2026-01-01'], $this->req), 'user');
        $this->assertSame([], $this->pr->contracts($this->actor($this->dirB)));
        $this->assertCount(1, $this->pr->contracts($this->actor($this->dirA)));
        $this->expectException(HttpException::class);
        $this->pr->contracts($this->actor($this->teacher)); // aucun droit RH
    }

    // ---------- paie ----------

    public function testPayrollLifecycleFourEyesAndAccounting(): void
    {
        $this->contract($this->teacher, '300000');
        $p = gmdate('Y-m');
        $run = $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], $p, $this->req);
        $this->fails(fn () => $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], $p, $this->req), 'period');
        $line = (int) $this->db->value('SELECT l.id FROM payroll_lines l JOIN payroll_runs r ON r.id = l.run_id WHERE r.uuid = ?', [$run]);
        $this->fails(fn () => $this->pr->updateLine($this->actor($this->compta), $run, $line, ['deductions' => '400000'], $this->req), 'deductions');
        $this->fails(fn () => $this->pr->updateLine($this->actor($this->compta), $run, $line, ['deductions' => '12.5'], $this->req), 'gross');
        $this->pr->updateLine($this->actor($this->compta), $run, $line, ['deductions' => '25000', 'employer_charges' => '40000'], $this->req);
        $r = $this->pr->showRun($this->actor($this->compta), $run);
        $this->assertSame([300000, 25000, 40000, 275000], [(int) $r['total_gross'], (int) $r['total_deductions'], (int) $r['total_employer'], (int) $r['total_net']]);
        // le préparateur ne valide pas, même avec la permission
        try {
            $this->pr->validate($this->actor($this->compta, ['payroll.validate']), $run, $this->req);
            $this->fail('Quatre yeux non respectés');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->status);
        }
        try {
            $this->pr->validate($this->actor($this->dirB), $run, $this->req);
            $this->fail('Périmètre non respecté');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status);
        }
        $this->fails(fn () => $this->pr->pay($this->actor($this->compta), $run, $this->cash, $this->req), 'run'); // pas encore validée
        $this->pr->validate($this->actor($this->dirA), $run, $this->req);
        $this->fails(fn () => $this->pr->updateLine($this->actor($this->compta), $run, $line, ['deductions' => '1'], $this->req), 'run'); // gelée
        $entry = $this->db->all("SELECT a.code, l.debit, l.credit FROM journal_entry_lines l JOIN accounts a ON a.id = l.account_id JOIN journal_entries e ON e.id = l.entry_id WHERE e.source_type = 'PAYROLL' ORDER BY l.line_no");
        $this->assertSame([['661', 340000, 0], ['421', 0, 275000], ['431', 0, 65000]], array_map(static fn ($x) => [$x['code'], (int) $x['debit'], (int) $x['credit']], $entry));
        $this->assertSame([], $this->acct->verify());
        $this->fails(fn () => $this->pr->pay($this->actor($this->compta), $run, $this->cash, $this->req), 'account'); // caisse vide
        $payer = $this->billing->createPayer($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille hr'], $this->req);
        $this->pay->record($this->actor($this->caisse), ['payer' => $payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => '300000'], $this->req);
        $this->pr->pay($this->actor($this->compta), $run, $this->cash, $this->req);
        $this->assertSame(25000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
        $this->assertSame('PAYE', $this->pr->showRun($this->actor($this->compta), $run)['status']);
        $this->fails(fn () => $this->pr->pay($this->actor($this->compta), $run, $this->cash, $this->req), 'run');
        $this->assertSame([], $this->acct->verify());
    }

    public function testVerifyDetectsPayrollTampering(): void
    {
        $this->contract($this->teacher);
        $run = $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m'), $this->req);
        $this->pr->validate($this->actor($this->dirA), $run, $this->req);
        $this->assertSame([], $this->acct->verify());
        $this->db->execute("UPDATE payroll_runs SET total_gross = total_gross + 1, total_net = total_net + 1 WHERE uuid = ?", [$run]);
        $this->assertNotSame([], $this->acct->verify());
    }

    public function testPayrollNeedsContractsAndNoFuturePeriod(): void
    {
        $this->fails(fn () => $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m'), $this->req), 'period'); // aucun contrat
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM payroll_runs'), 'transaction annulée');
        $this->contract($this->teacher);
        $this->fails(fn () => $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m', strtotime('+2 months')), $this->req), 'period');
        $this->fails(fn () => $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], '2026-13', $this->req), 'period');
    }

    public function testPayrollDatabaseGuards(): void
    {
        $this->contract($this->teacher);
        $run = $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m'), $this->req);
        foreach ([
            "UPDATE payroll_runs SET validated_by = created_by WHERE uuid = '$run'",
            "UPDATE payroll_runs SET status = 'VALIDE' WHERE uuid = '$run'",
            'UPDATE payroll_lines SET net = net + 1',
            'UPDATE payroll_lines SET deductions = gross + 1, net = 0',
        ] as $sql) {
            try {
                $this->db->execute($sql);
                $this->fail("Accepté : $sql");
            } catch (\PDOException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---------- abonnements ----------

    private function service(string $code, string $category): string
    {
        return $this->billing->createService($this->actor($this->compta), ['code' => $code, 'label' => ucfirst(strtolower($category)) . ' mensuel', 'category' => $category], $this->req);
    }

    private function payer(string $name = 'Famille abo'): string
    {
        return $this->billing->createPayer($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => $name], $this->req);
    }

    public function testSubscriptionPermissionsPerCategory(): void
    {
        $tr = $this->service('TRANSP_T', 'TRANSPORT');
        $ca = $this->service('CANT_T', 'RESTAURATION');
        $payer = $this->payer();
        $in = ['child' => $this->child['uuid'], 'payer' => $payer, 'start_date' => gmdate('Y-m-d'), 'unit_price' => '20000'];
        try {
            $this->sub->create($this->actor($this->trans), ['service' => $ca] + $in, $this->req);
            $this->fail('Le responsable transport ne gère pas la restauration');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->status);
        }
        $s = $this->sub->create($this->actor($this->trans), ['service' => $tr] + $in, $this->req);
        $this->fails(fn () => $this->sub->create($this->actor($this->trans), ['service' => $tr] + $in, $this->req), 'child'); // doublon actif
        $this->sub->create($this->actor($this->cater), ['service' => $ca] + $in, $this->req);
        // chacun ne voit que sa catégorie ; le comptable voit tout
        $this->assertSame(['TRANSPORT'], array_unique(array_column($this->sub->list($this->actor($this->trans)), 'category')));
        $this->assertCount(2, $this->sub->list($this->actor($this->compta)));
        $this->sub->end($this->actor($this->trans), $s, gmdate('Y-m-d'), $this->req);
        $this->sub->create($this->actor($this->trans), ['service' => $tr] + $in, $this->req); // réabonnement possible après fin
        $this->expectException(HttpException::class);
        $this->sub->create($this->actor($this->teacher), ['service' => $tr] + $in, $this->req);
    }

    public function testSubscriptionRejectsForeignAntenneAndNonServiceCategories(): void
    {
        $tr = $this->service('TRANSP_X', 'TRANSPORT');
        $scol = $this->service('SCOL_X', 'SCOLARITE');
        $payerB = $this->billing->createPayer($this->actor($this->makeUser('compta.b@hr.local', ['comptable'], ['HR_B'], self::MFA)), ['antenne' => $this->antB['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille B'], $this->req);
        $t = $this->actor($this->trans);
        $this->fails(fn () => $this->sub->create($t, ['service' => $tr, 'child' => $this->child['uuid'], 'payer' => $payerB, 'start_date' => gmdate('Y-m-d')], $this->req), 'payer');
        $this->fails(fn () => $this->sub->create($t, ['service' => $scol, 'child' => $this->child['uuid'], 'payer' => $this->payer(), 'start_date' => gmdate('Y-m-d')], $this->req), 'service');
        $this->fails(fn () => $this->sub->create($t, ['service' => $tr, 'child' => $this->child['uuid'], 'payer' => $this->payer('Autre'), 'start_date' => gmdate('Y-m-d'), 'unit_price' => '12.5'], $this->req), 'unit_price');
    }

    public function testMonthlyBillingCreatesIdempotentDraftsPerPayer(): void
    {
        $tr = $this->service('TRANSP_B', 'TRANSPORT');
        $ca = $this->service('CANT_B', 'RESTAURATION');
        $payer = $this->payer();
        $now = gmdate('Y-m-d H:i:s');
        $id2 = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'EC-TST-HR2', 'last_name' => 'SIGMA', 'first_name' => 'Fictif', 'birth_date' => '2015-05-05', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $this->antA['id'], 'created_at' => $now, 'updated_at' => $now]);
        $child2 = (string) $this->db->value('SELECT uuid FROM children WHERE id = ?', [$id2]);
        $start = gmdate('Y-m-01', strtotime('-2 months'));
        $this->sub->create($this->actor($this->trans), ['service' => $tr, 'child' => $this->child['uuid'], 'payer' => $payer, 'start_date' => $start, 'unit_price' => '20000'], $this->req);
        $this->sub->create($this->actor($this->cater), ['service' => $ca, 'child' => $child2, 'payer' => $payer, 'start_date' => $start, 'unit_price' => '15000'], $this->req);
        $this->sub->create($this->actor($this->cater), ['service' => $ca, 'child' => $this->child['uuid'], 'payer' => $payer, 'start_date' => $start], $this->req); // sans prix ni tarif : ignoré
        $a = $this->actor($this->compta);
        $res = $this->sub->generate($a, $this->antA['uuid'], gmdate('Y-m'), $this->req);
        $this->assertSame(2, $res['lines']);
        $this->assertSame(1, $res['drafts'], 'un seul brouillon pour le même payeur');
        $this->assertCount(1, $res['skipped']);
        $again = $this->sub->generate($a, $this->antA['uuid'], gmdate('Y-m'), $this->req);
        $this->assertSame(0, $again['lines'], 'idempotent');
        $inv = $this->db->one("SELECT * FROM invoices WHERE status = 'BROUILLON' ORDER BY id DESC LIMIT 1");
        $this->assertSame(35000, (int) $inv['total']);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM invoices WHERE status <> 'BROUILLON'"), 'jamais émise automatiquement');
    }

    public function testBillingRequiresBillingPermissionAndPastOrCurrentMonth(): void
    {
        $this->fails(fn () => $this->sub->generate($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m', strtotime('+3 months')), $this->req), 'period');
        $this->expectException(HttpException::class);
        $this->sub->generate($this->actor($this->trans), $this->antA['uuid'], gmdate('Y-m'), $this->req);
    }

    // ---------- accès web ----------

    public function testAccessAndWeb(): void
    {
        $has = fn (array $u, string $p): bool => $this->actor($u)->can($p);
        $this->assertTrue($has($this->dirA, 'hr.manage'));
        $this->assertFalse($has($this->dirA, 'payroll.prepare'));
        $this->assertFalse($has($this->dirA, 'payroll.pay'));
        $this->assertTrue($has($this->compta, 'payroll.prepare'));
        $this->assertFalse($has($this->compta, 'payroll.validate'));
        $this->assertFalse($has($this->compta, 'hr.manage'));
        foreach ([$this->caisse, $this->teacher, $this->trans, $this->cater] as $u) {
            $this->assertFalse($has($u, 'hr.view'));
        }
        $this->contract($this->teacher);
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get('/hr/contracts')->status);
        $this->assertSame(403, $this->client()->loginAs($this->trans)->get('/hr/contracts')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/hr/payroll')->status);
        $this->assertSame(403, $this->client()->loginAs($this->caisse)->get('/operations/subscriptions')->status);
        $this->assertSame(200, $this->client()->loginAs($this->trans)->get('/operations/subscriptions')->status);
        $run = $this->pr->createRun($this->actor($this->compta), $this->antA['uuid'], gmdate('Y-m'), $this->req);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/hr/payroll/$run")->status);
        $this->assertSame(419, $this->client()->loginAs($this->compta)->post('/hr/payroll', ['antenne' => $this->antA['uuid'], 'period' => '2026-01'], false)->status);
        $c = $this->client()->loginAs($this->compta);
        foreach (['/hr/contracts', '/hr/payroll', "/hr/payroll/$run", '/operations/subscriptions'] as $path) {
            $body = $c->get($path)->body;
            $this->assertSame(200, $c->get($path)->status, $path);
            $this->assertStringNotContainsString(' style=', $body, $path);
            $this->assertStringNotContainsString('onclick=', $body, $path);
        }
        $this->assertStringContainsString('aucun barème', $c->get('/hr/payroll')->body);
    }
}
