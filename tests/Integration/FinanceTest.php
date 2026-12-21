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
use Tests\TestCase;

/** Phase 4a : facturation, encaissements, trésorerie, comptabilité. Données fictives, aucune donnée réelle. */
final class FinanceTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $antA;
    private array $antB;
    private array $compta;
    private array $caisse;
    private array $dirA;
    private array $dirB;
    private array $dg;
    private array $secr;
    private BillingService $billing;
    private PaymentService $pay;
    private AccountingService $acct;
    private Request $req;
    private string $payer;
    private string $svc;
    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antA = $this->makeAntenne('FN_A');
        $this->antB = $this->makeAntenne('FN_B');
        $this->compta = $this->makeUser('compta@fn.local', ['comptable'], ['FN_A'], self::MFA);
        $this->caisse = $this->makeUser('caisse@fn.local', ['caissier'], ['FN_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@fn.local', ['directeur_antenne'], ['FN_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@fn.local', ['directeur_antenne'], ['FN_B'], self::MFA);
        $this->dg = $this->makeUser('dg@fn.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->secr = $this->makeUser('secr@fn.local', ['secretaire'], ['FN_A'], self::MFA);
        $c = $this->client()->app->c;
        $this->billing = $c->get(BillingService::class);
        $this->pay = $c->get(PaymentService::class);
        $this->acct = $c->get(AccountingService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
        // exercice comptable de l'année courante (annulé en fin de test)
        $this->acct->openFiscalYear($this->actor($this->dg, ['acct.manage']), (int) gmdate('Y'), $this->req);
        $this->svc = $this->billing->createService($this->actor($this->compta), ['code' => 'INSC_TEST', 'label' => 'Inscription test', 'category' => 'INSCRIPTION'], $this->req);
        $this->payer = $this->billing->createPayer($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille FICTIVE'], $this->req);
        $this->cash = $this->pay->createAccount($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'CAISSE', 'name' => 'Caisse test'], $this->req);
    }

    /** @param list<string> $extra */
    private function actor(array $u, array $extra = []): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], array_values(array_unique(array_merge($ac->permissionsFor((int) $u['id']), $extra))), $ac->scopeFor((int) $u['id']));
    }

    private function issued(int $amount = 100000, ?string $payer = null): string
    {
        $a = $this->actor($this->compta);
        $inv = $this->billing->createDraft($a, ['antenne' => $this->antA['uuid'], 'payer' => $payer ?? $this->payer], $this->req);
        $this->billing->addLine($a, $inv, ['service' => $this->svc, 'unit_price' => (string) $amount], $this->req);
        $this->billing->issue($a, $inv, $this->req);
        return $inv;
    }

    private function cashPayment(int $amount): string
    {
        return $this->pay->record($this->actor($this->caisse), ['payer' => $this->payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => (string) $amount], $this->req);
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

    // ---------- facturation ----------

    public function testIssuePostsBalancedEntryAndFreezesInvoice(): void
    {
        $uuid = $this->issued(150000);
        $i = $this->billing->show($this->actor($this->compta), $uuid);
        $this->assertSame('EMISE', $i['status']);
        $this->assertMatchesRegularExpression('/^FAC-\d{4}-000001$/', $i['number']);
        $e = $this->acct->entry($this->actor($this->compta, ['acct.view']), $i['entry_uuid']);
        $this->assertSame(150000, (int) $e['total_debit']);
        $this->assertSame((int) $e['total_debit'], (int) $e['total_credit']);
        $this->assertSame('411', $e['lines'][0]['code']);
        $this->assertSame('7061', $e['lines'][1]['code']);
        $this->fails(fn () => $this->billing->addLine($this->actor($this->compta), $uuid, ['service' => $this->svc, 'unit_price' => '1000'], $this->req), 'invoice');
        $this->assertSame([], $this->acct->verify());
    }

    public function testInvoiceAndReceiptHavePrintableLayout(): void
    {
        $inv = $this->issued(150000);
        $pay = $this->cashPayment(100000);
        $this->pay->allocate($this->actor($this->caisse), $pay, $inv, '100000', $this->req);
        $c = $this->client()->loginAs($this->compta);
        $body = $c->get("/finance/invoices/$inv")->body;
        foreach (['print-head', 'print-signatures', 'data-print', 'Document édité le'] as $needle) {
            $this->assertStringContainsString($needle, $body, $needle);
        }
        $this->assertDoesNotMatchRegularExpression('/\d{4}-\d{2}-\d{2}/', strip_tags($body), 'dates au format français');
        $c2 = $this->client()->loginAs($this->caisse);
        $r = $c2->get("/finance/payments/$pay")->body;
        foreach (['print-head', 'print-signatures', 'data-print'] as $needle) {
            $this->assertStringContainsString($needle, $r, $needle);
        }
    }

    public function testInvoiceNumbersAreGaplessAndMoneyIsIntegerOnly(): void
    {
        $this->issued();
        $second = $this->billing->show($this->actor($this->compta), $this->issued());
        $this->assertMatchesRegularExpression('/-000002$/', $second['number']);
        $a = $this->actor($this->compta);
        $d = $this->billing->createDraft($a, ['antenne' => $this->antA['uuid'], 'payer' => $this->payer], $this->req);
        foreach (['1500.50', '-5', '1e3', 'abc', '0'] as $bad) {
            $this->fails(fn () => $this->billing->addLine($a, $d, ['service' => $this->svc, 'unit_price' => $bad], $this->req), 'unit_price');
        }
        $this->fails(fn () => $this->billing->addLine($a, $d, ['service' => $this->svc, 'unit_price' => '1000', 'discount' => '2000'], $this->req), 'discount');
    }

    public function testTariffUsedWhenPriceBlankAndAntenneOverridesGeneral(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $yid = $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => '2096-2097', 'start_date' => '2096-09-01', 'end_date' => '2097-07-31', 'is_current' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $yu = (string) $this->db->value('SELECT uuid FROM school_years WHERE id = ?', [$yid]);
        $this->billing->setTariff($this->actor($this->dg, ['catalog.manage']), $this->svc, $yu, '', '50000', $this->req);
        $this->billing->setTariff($this->actor($this->compta), $this->svc, $yu, $this->antA['uuid'], '70000', $this->req);
        $a = $this->actor($this->compta);
        $d = $this->billing->createDraft($a, ['antenne' => $this->antA['uuid'], 'payer' => $this->payer, 'school_year' => $yu], $this->req);
        $this->billing->addLine($a, $d, ['service' => $this->svc], $this->req);
        $this->assertSame(70000, (int) $this->billing->find($a, $d)['total']);
        // un tarif général est réservé au périmètre « toutes antennes »
        $this->fails(fn () => $this->billing->setTariff($a, $this->svc, $yu, '', '1000', $this->req), 'antenne');
    }

    public function testCreditNoteLimitsAndReconciliation(): void
    {
        $inv = $this->issued(100000);
        $a = $this->actor($this->compta);
        $this->fails(fn () => $this->billing->credit($a, $inv, ['service' => $this->svc, 'amount' => '100001', 'reason' => 'Erreur de saisie'], $this->req), 'amount');
        $this->fails(fn () => $this->billing->credit($a, $inv, ['service' => $this->svc, 'amount' => '1000', 'reason' => 'x'], $this->req), 'reason');
        $cn = $this->billing->credit($a, $inv, ['service' => $this->svc, 'amount' => '30000', 'reason' => 'Remise accordée', 'idempotency_key' => 'credit-key-0001'], $this->req);
        $this->assertSame($cn, $this->billing->credit($a, $inv, ['service' => $this->svc, 'amount' => '30000', 'reason' => 'Remise accordée', 'idempotency_key' => 'credit-key-0001'], $this->req), 'idempotent');
        $this->assertSame(70000, $this->billing->show($a, $inv)['balance']);
        $this->fails(fn () => $this->billing->credit($a, $inv, ['service' => $this->svc, 'amount' => '70001', 'reason' => 'Trop élevé'], $this->req), 'amount');
        $this->assertSame([], $this->acct->verify());
        // un caissier ne peut pas émettre d'avoir
        $this->expectException(HttpException::class);
        $this->billing->credit($this->actor($this->caisse), $inv, ['service' => $this->svc, 'amount' => '1000', 'reason' => 'Test droits'], $this->req);
    }

    public function testCreditNoteOnlyOnUnpaidPart(): void
    {
        $inv = $this->issued(100000);
        $p = $this->cashPayment(100000);
        $this->pay->allocate($this->actor($this->caisse), $p, $inv, '80000', $this->req);
        $this->fails(fn () => $this->billing->credit($this->actor($this->compta), $inv, ['service' => $this->svc, 'amount' => '30000', 'reason' => 'Trop élevé'], $this->req), 'amount');
    }

    public function testDraftIdempotencyKey(): void
    {
        $a = $this->actor($this->compta);
        $in = ['antenne' => $this->antA['uuid'], 'payer' => $this->payer, 'idempotency_key' => 'draft-key-00001'];
        $this->assertSame($this->billing->createDraft($a, $in, $this->req), $this->billing->createDraft($a, $in, $this->req));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM invoices WHERE idempotency_key = 'draft-key-00001'"));
    }

    // ---------- encaissements ----------

    public function testCashPaymentConfirmedWithReceiptJournalAndTreasury(): void
    {
        $p = $this->cashPayment(25000);
        $row = $this->pay->show($this->actor($this->caisse), $p);
        $this->assertSame('CONFIRME', $row['status']);
        $this->assertMatchesRegularExpression('/^REC-\d{4}-000001$/', $row['receipt_no']);
        $this->assertSame(25000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM financial_transactions WHERE source_type = 'PAYMENT' AND source_id = ?", [$p]));
        $this->assertSame([], $this->acct->verify());
    }

    public function testEarlyPaymentThenPartialAllocationsAndLimits(): void
    {
        $p = $this->cashPayment(100000); // paiement sans facture (anticipé)
        $inv = $this->issued(60000);
        $other = $this->issued(80000);
        $c = $this->actor($this->caisse);
        $this->pay->allocate($c, $p, $inv, '40000', $this->req);
        $this->fails(fn () => $this->pay->allocate($c, $p, $inv, '30000', $this->req), 'amount');   // dépasse le solde de la facture
        $this->pay->allocate($c, $p, $inv, '20000', $this->req);
        $this->fails(fn () => $this->pay->allocate($c, $p, $other, '50000', $this->req), 'amount');  // dépasse le disponible du paiement
        $this->pay->allocate($c, $p, $other, '40000', $this->req);
        $this->assertSame(0, $this->pay->show($c, $p)['free']);
        $this->assertSame(0, $this->billing->show($c, $inv)['balance']);
        $this->assertSame([], $this->acct->verify());
    }

    public function testCannotAllocateToAnotherPayersInvoiceOrUnconfirmedPayment(): void
    {
        $other = $this->billing->createPayer($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => 'Autre famille'], $this->req);
        $inv = $this->issued(50000, $other);
        $p = $this->cashPayment(50000);
        $this->fails(fn () => $this->pay->allocate($this->actor($this->caisse), $p, $inv, '1000', $this->req), 'invoice');
        $bank = $this->pay->createAccount($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'BANQUE', 'name' => 'Banque test'], $this->req);
        $pending = $this->pay->record($this->actor($this->caisse), ['payer' => $this->payer, 'account' => $bank, 'method' => 'VIREMENT', 'amount' => '5000'], $this->req);
        $own = $this->issued(5000);
        $this->fails(fn () => $this->pay->allocate($this->actor($this->caisse), $pending, $own, '5000', $this->req), 'payment');
        $this->pay->confirm($this->actor($this->caisse), $pending, $this->req); // virement vu au relevé
        $this->pay->allocate($this->actor($this->caisse), $pending, $own, '5000', $this->req);
        $this->assertSame([], $this->acct->verify());
    }

    public function testPaymentMethodMustMatchAccountType(): void
    {
        $this->fails(fn () => $this->pay->record($this->actor($this->caisse), ['payer' => $this->payer, 'account' => $this->cash, 'method' => 'VIREMENT', 'amount' => '1000'], $this->req), 'account');
        $this->fails(fn () => $this->pay->record($this->actor($this->caisse), ['payer' => $this->payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => '10.5'], $this->req), 'amount');
    }

    public function testMobileMoneyNeverConfirmedWithoutProvider(): void
    {
        $mm = $this->pay->createAccount($this->actor($this->compta), ['antenne' => $this->antA['uuid'], 'type' => 'MOBILE_MONEY', 'name' => 'Mobile test'], $this->req);
        $c = $this->actor($this->caisse);
        $this->fails(fn () => $this->pay->record($c, ['payer' => $this->payer, 'account' => $mm, 'method' => 'MOBILE_MONEY', 'amount' => '5000'], $this->req), 'provider_ref');
        $p = $this->pay->record($c, ['payer' => $this->payer, 'account' => $mm, 'method' => 'MOBILE_MONEY', 'amount' => '5000', 'provider_ref' => 'TX-FICTIVE-1'], $this->req);
        $this->assertSame('EN_ATTENTE', $this->pay->show($c, $p)['status']);
        $this->fails(fn () => $this->pay->confirm($c, $p, $this->req), 'payment'); // ManualProvider : verdict inconnu
        $this->assertSame('EN_ATTENTE', $this->pay->show($c, $p)['status']);
        // même en SQL direct, la base refuse un Mobile Money confirmé sans prestataire
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE payments SET status = 'CONFIRME', receipt_no = 'REC-X', confirmation_source = 'CAISSIER' WHERE uuid = ?", [$p]);
    }

    public function testPaymentIdempotency(): void
    {
        $in = ['payer' => $this->payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => '7000', 'idempotency_key' => 'pay-key-000001'];
        $c = $this->actor($this->caisse);
        $this->assertSame($this->pay->record($c, $in, $this->req), $this->pay->record($c, $in, $this->req));
        $this->assertSame(7000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
    }

    // ---------- remboursements ----------

    public function testRefundFourEyesAndFreePartOnly(): void
    {
        $inv = $this->issued(100000);
        $p = $this->cashPayment(100000);
        $this->pay->allocate($this->actor($this->caisse), $p, $inv, '60000', $this->req);
        $cp = $this->actor($this->compta);
        $this->fails(fn () => $this->pay->requestRefund($cp, $p, ['amount' => '40001', 'reason' => 'Trop perçu'], $this->req), 'amount'); // seule la part non affectée
        $rf = $this->pay->requestRefund($cp, $p, ['amount' => '40000', 'reason' => 'Trop perçu', 'idempotency_key' => 'refund-key-0001'], $this->req);
        $this->assertSame($rf, $this->pay->requestRefund($cp, $p, ['amount' => '40000', 'reason' => 'Trop perçu', 'idempotency_key' => 'refund-key-0001'], $this->req));
        // le demandeur ne peut pas approuver sa propre demande, même s'il détenait la permission
        $self = $this->actor($this->compta, ['payments.refund.approve']);
        try {
            $this->pay->decideRefund($self, $rf, true, $this->req);
            $this->fail('Quatre yeux non respectés');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->status);
        }
        // un directeur d'une autre antenne ne voit pas la demande
        try {
            $this->pay->decideRefund($this->actor($this->dirB), $rf, true, $this->req);
            $this->fail('Périmètre non respecté');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status);
        }
        $this->pay->decideRefund($this->actor($this->dirA), $rf, true, $this->req);
        $this->assertSame(60000, (int) $this->db->value('SELECT balance FROM financial_accounts WHERE uuid = ?', [$this->cash]));
        $this->fails(fn () => $this->pay->decideRefund($this->actor($this->dirA), $rf, true, $this->req), 'refund'); // déjà traité
        $this->assertSame([], $this->acct->verify());
    }

    public function testRefundFourEyesEnforcedByDatabaseToo(): void
    {
        $p = $this->cashPayment(10000);
        $rf = $this->pay->requestRefund($this->actor($this->compta), $p, ['amount' => '1000', 'reason' => 'Erreur caisse'], $this->req);
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE refunds SET decided_by = requested_by, status = 'PAYE' WHERE uuid = ?", [$rf]);
    }

    public function testCashierCannotRequestOrApproveRefund(): void
    {
        $p = $this->cashPayment(10000);
        $this->expectException(HttpException::class);
        $this->pay->requestRefund($this->actor($this->caisse), $p, ['amount' => '1000', 'reason' => 'Erreur caisse'], $this->req);
    }

    // ---------- comptabilité ----------

    public function testUnbalancedAndInvalidEntriesRefused(): void
    {
        $a = $this->actor($this->compta);
        $base = ['entry_date' => gmdate('Y-m-d'), 'antenne' => $this->antA['uuid'], 'label' => 'Régularisation fictive'];
        $this->fails(fn () => $this->acct->manualEntry($a, $base + ['lines' => [['account' => '604', 'debit' => '1000'], ['account' => '401', 'credit' => '900']]], $this->req), 'lines');
        $this->fails(fn () => $this->acct->manualEntry($a, $base + ['lines' => [['account' => '604', 'debit' => '1000', 'credit' => '1000'], ['account' => '401', 'credit' => '0']]], $this->req), 'lines');
        $this->fails(fn () => $this->acct->manualEntry($a, $base + ['lines' => [['account' => '604', 'debit' => '1000']]], $this->req), 'lines');
        // comptes réservés à la comptabilisation automatique
        $this->fails(fn () => $this->acct->manualEntry($a, $base + ['lines' => [['account' => '411', 'debit' => '1000'], ['account' => '401', 'credit' => '1000']]], $this->req), 'lines');
    }

    public function testEntriesAreImmutableInDatabase(): void
    {
        $this->issued();
        foreach ([
            'UPDATE journal_entries SET label = \'x\'',
            'DELETE FROM journal_entries',
            'UPDATE journal_entry_lines SET debit = debit + 1',
            'DELETE FROM journal_entry_lines',
        ] as $sql) {
            try {
                $this->db->execute($sql);
                $this->fail("Modification acceptée : $sql");
            } catch (\PDOException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->cashPayment(1000);
        $this->expectException(\PDOException::class);
        $this->db->execute('UPDATE financial_transactions SET amount = amount + 1');
    }

    public function testDatabaseRejectsUnbalancedEntry(): void
    {
        $this->expectException(\PDOException::class);
        $this->db->insert('journal_entries', [
            'uuid' => Uuid::v4(), 'journal_id' => (int) $this->db->value("SELECT id FROM journals WHERE code = 'OD'"), 'fiscal_year_id' => (int) $this->db->value('SELECT MAX(id) FROM accounting_fiscal_years'),
            'period_id' => (int) $this->db->value('SELECT MAX(id) FROM accounting_periods'), 'entry_no' => 999, 'entry_date' => gmdate('Y-m-d'), 'label' => 'Déséquilibre', 'total_debit' => 10, 'total_credit' => 9, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function testManualEntryReversalOnceAndAutomaticEntriesNotReversible(): void
    {
        $a = $this->actor($this->compta);
        $e = $this->acct->manualEntry($a, ['entry_date' => gmdate('Y-m-d'), 'antenne' => $this->antA['uuid'], 'label' => 'Achat fictif', 'lines' => [['account' => '604', 'debit' => '8000'], ['account' => '401', 'credit' => '8000']]], $this->req);
        $acc = $this->actor($this->compta, ['acct.view']);
        $rev = $this->acct->reverse($a, $e, 'Saisie erronée', $this->req);
        $this->assertNotSame($e, $rev);
        $this->assertSame($rev, $this->acct->entry($acc, $e)['reversed_by']);
        $this->assertSame(0, array_sum(array_map(static fn ($r) => (int) $r['solde'], $this->acct->trialBalance($acc, gmdate('Y-01-01'), gmdate('Y-12-31'))['rows'])));
        $this->fails(fn () => $this->acct->reverse($a, $e, 'Deuxième fois', $this->req), 'entry');
        $inv = $this->billing->show($acc, $this->issued());
        $this->fails(fn () => $this->acct->reverse($a, $inv['entry_uuid'], 'Écriture automatique', $this->req), 'entry');
    }

    public function testClosedPeriodAndUnvalidatedReferential(): void
    {
        $dg = $this->actor($this->dg);
        $period = (int) $this->db->value('SELECT p.id FROM accounting_periods p WHERE p.start_date <= ? AND p.end_date >= ?', [gmdate('Y-m-d'), gmdate('Y-m-d')]);
        $this->fails(fn () => $this->acct->closePeriod($dg, $period, $this->req), 'period'); // référentiel non validé
        $this->db->execute("UPDATE settings SET setting_value = '1' WHERE antenne_id IS NULL AND setting_key = 'accounting.referential_validated'");
        try {
            $this->acct->closePeriod($this->actor($this->compta), $period, $this->req);
            $this->fail('Le comptable ne clôture pas');
        } catch (HttpException) {
            $this->addToAssertionCount(1);
        }
        $this->acct->closePeriod($dg, $period, $this->req);
        $this->fails(fn () => $this->issued(), 'date'); // plus aucune écriture dans une période clôturée
    }

    public function testVerifyDetectsTampering(): void
    {
        $inv = $this->issued(100000);
        $p = $this->cashPayment(100000);
        $this->pay->allocate($this->actor($this->caisse), $p, $inv, '100000', $this->req);
        $this->assertSame([], $this->acct->verify());
        $this->db->execute("UPDATE invoices SET paid_total = 0, credited_total = 0 WHERE uuid = ?", [$inv]);
        $this->assertNotSame([], $this->acct->verify());
    }

    // ---------- accès, périmètre, web ----------

    public function testLeastPrivilegeGrants(): void
    {
        $has = fn (array $u, string $p): bool => $this->actor($u)->can($p);
        $this->assertFalse($has($this->compta, 'acct.close'));
        $this->assertFalse($has($this->compta, 'payments.refund.approve'));
        $this->assertTrue($has($this->compta, 'billing.credit'));
        $this->assertFalse($has($this->caisse, 'billing.manage'));
        $this->assertFalse($has($this->caisse, 'payments.refund.request'));
        $this->assertTrue($has($this->dirA, 'payments.refund.approve'));
        $this->assertFalse($has($this->dirA, 'billing.manage'));
        $this->assertTrue($has($this->dg, 'acct.close'));
        foreach (['billing.view', 'payments.view', 'acct.view', 'payments.receive'] as $p) {
            $this->assertFalse($has($this->secr, $p), $p);
        }
        // aucun rôle financier n'ouvre le dossier clinique ni la liste des enfants
        foreach ([$this->compta, $this->caisse] as $u) {
            $this->assertFalse($has($u, 'children.view'));
            $this->assertFalse($has($u, 'clinical.view'));
        }
    }

    public function testScopeIsolationOverHttp(): void
    {
        $inv = $this->issued();
        $p = $this->cashPayment(1000);
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get("/finance/invoices/$inv")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/finance/invoices/$inv")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/finance/payments/$p")->status);
        $this->assertSame(403, $this->client()->loginAs($this->secr)->get('/finance/invoices')->status);
        $this->assertSame(403, $this->client()->loginAs($this->caisse)->get('/finance/accounting/entries')->status);
        $this->assertSame(403, $this->client()->loginAs($this->caisse)->post('/finance/invoices', ['antenne' => $this->antA['uuid'], 'payer' => $this->payer])->status);
    }

    public function testWebFlowCsrfEscapingAndNoInlineStyle(): void
    {
        $c = $this->client()->loginAs($this->compta);
        $this->assertSame(419, $this->client()->loginAs($this->compta)->post('/finance/payers', ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => 'X'], false)->status);
        $this->assertSame(302, $c->post('/finance/payers', ['antenne' => $this->antA['uuid'], 'type' => 'FAMILLE', 'name' => '<script>alert(1)</script>'])->status);
        $r = $c->post('/finance/invoices', ['antenne' => $this->antA['uuid'], 'payer' => $this->payer]);
        $this->assertSame(302, $r->status);
        $draft = basename($r->headers['Location']);
        $this->assertSame(302, $c->post("/finance/invoices/$draft/lines", ['service' => $this->svc, 'unit_price' => '12000'])->status);
        $this->assertSame(302, $c->post("/finance/invoices/$draft/issue")->status);
        $pages = ['/finance/payers', '/finance/catalog', "/finance/invoices/$draft", '/finance/invoices', '/finance/payments', '/finance/accounts', '/finance/accounting/entries', '/finance/accounting/ledger', '/finance/accounting/trial-balance', '/finance/accounting/periods', '/finance/accounting/entries/new'];
        foreach ($pages as $path) {
            $body = $c->get($path)->body;
            $this->assertStringNotContainsString('<script>alert(1)', $body, $path);
            $this->assertStringNotContainsString(' style=', $body, $path);
            $this->assertStringNotContainsString('onclick=', $body, $path);
        }
        $this->assertStringContainsString('&lt;script&gt;', $c->get('/finance/payers')->body);
        $this->assertStringContainsString('non validé', $c->get('/finance/accounting/entries')->body);
    }

    public function testCashierWebFlow(): void
    {
        $c = $this->client()->loginAs($this->caisse);
        $r = $c->post('/finance/payments', ['payer' => $this->payer, 'account' => $this->cash, 'method' => 'ESPECES', 'amount' => '15000', 'idempotency_key' => 'web-pay-key-001']);
        $this->assertSame(302, $r->status);
        $show = $c->get($r->headers['Location']);
        $this->assertSame(200, $show->status);
        $this->assertStringContainsString('REC-', $show->body);
        $this->assertStringContainsString(\App\Core\Money::format(15000), html_entity_decode($show->body));
    }
}
