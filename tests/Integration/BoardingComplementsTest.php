<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\BillingService;
use App\Services\Boarding\BoardingBillingService;
use App\Services\GuardianService;
use Tests\TestCase;

/** Phase 7a bis : internat — rapports relus, personnel, activités, facturation. Données fictives. */
final class BoardingComplementsTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dirA;
    private array $dirB;
    private array $educ;
    private array $both;
    private array $surv;
    private array $compta;
    private array $child;
    private array $parent;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('BX_A');
        $this->b = $this->makeAntenne('BX_B');
        $this->dirA = $this->makeUser('dir.a@bx.local', ['directeur_antenne'], ['BX_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@bx.local', ['directeur_antenne'], ['BX_B'], self::MFA);
        $this->educ = $this->makeUser('educ@bx.local', ['educateur_specialise'], ['BX_A'], self::MFA);
        $this->both = $this->makeUser('both@bx.local', ['educateur_specialise', 'directeur_antenne'], ['BX_A'], self::MFA);
        $this->surv = $this->makeUser('surv@bx.local', ['surveillant_internat'], ['BX_A'], self::MFA);
        $this->compta = $this->makeUser('compta@bx.local', ['comptable'], ['BX_A'], self::MFA);
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'BX-1', 'last_name' => 'FICTIF', 'first_name' => 'Bx', 'birth_date' => '2015-05-05', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $this->a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => 'Bx', 'phone' => '+22500000000', 'email' => 'p@bx.local', 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $this->child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => 1, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions(true, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $this->parent = $this->makeUser('p@bx.local', ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $this->parent['id']], ['id' => $gid]);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function actor(array $u): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
    }

    private function admit(): string
    {
        $this->as($this->dirA)->post('/boarding/admissions', ['child' => $this->child['uuid'], 'start_date' => gmdate('Y-m-d', time() - 86400 * 5)]);
        return (string) $this->db->value('SELECT uuid FROM boarding_admissions ORDER BY id DESC LIMIT 1');
    }

    private function draft(array $by, string $adm, string $summary = 'SECRET-RAPPORT-FICTIF'): string
    {
        $r = $this->as($by)->post("/boarding/admissions/$adm/reports", ['period_start' => gmdate('Y-m-d', time() - 86400 * 4), 'period_end' => gmdate('Y-m-d'), 'summary' => $summary, 'progress' => 'Mieux']);
        $this->assertSame(302, $r->status, $r->body);
        return (string) $this->db->value('SELECT uuid FROM boarding_reports ORDER BY id DESC LIMIT 1');
    }

    public function testReportCircuitReviewerMustDifferFromAuthorAndParentsSeeOnlyPublished(): void
    {
        $adm = $this->admit();
        $this->assertSame(403, $this->as($this->surv)->post("/boarding/admissions/$adm/reports", ['summary' => 'x'])->status, 'surveillant sans boarding.report');
        $rep = $this->draft($this->educ, $adm);
        $this->assertStringNotContainsString('SECRET-RAPPORT-FICTIF', (string) $this->db->value('SELECT content_enc FROM boarding_reports WHERE uuid = ?', [$rep]), 'chiffré en base');
        $this->assertSame(404, $this->as($this->dirA)->get("/boarding/reports/$rep")->status, 'brouillon invisible des relecteurs');
        $this->assertSame(404, $this->as($this->dirB)->get("/boarding/reports/$rep")->status);
        $this->as($this->educ)->post("/boarding/reports/$rep/submit", []);
        $this->assertSame('SOUMIS', $this->db->value('SELECT status FROM boarding_reports WHERE uuid = ?', [$rep]));
        $this->assertSame(404, $this->as($this->dirB)->get("/boarding/reports/$rep")->status, 'hors périmètre');
        $this->assertSame(403, $this->as($this->educ)->post("/boarding/reports/$rep/review", ['decision' => 'approve'])->status, 'auteur sans droit de relecture');
        // renvoi : motif obligatoire
        $this->as($this->dirA)->post("/boarding/reports/$rep/review", ['decision' => 'return', 'reason' => '']);
        $this->assertSame('SOUMIS', $this->db->value('SELECT status FROM boarding_reports WHERE uuid = ?', [$rep]));
        $this->as($this->dirA)->post("/boarding/reports/$rep/review", ['decision' => 'return', 'reason' => 'Préciser les repas']);
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM boarding_reports WHERE uuid = ?', [$rep]));
        $this->as($this->educ)->post("/boarding/reports/$rep/submit", []);
        // un auteur habilité à relire ne relit pas son propre rapport
        $own = $this->draft($this->both, $adm, 'AUTRE');
        $this->as($this->both)->post("/boarding/reports/$own/submit", []);
        $this->assertSame(403, $this->as($this->both)->post("/boarding/reports/$own/review", ['decision' => 'approve'])->status);
        try {
            $this->db->execute("UPDATE boarding_reports SET status='VALIDE', validated_by = author_id, validated_at = NOW() WHERE uuid = ?", [$own]);
            $this->fail('le CHECK SQL aurait dû refuser');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
        // validation, puis publication motivée
        $this->as($this->dirA)->post("/boarding/reports/$rep/review", ['decision' => 'approve']);
        $this->assertSame('VALIDE', $this->db->value('SELECT status FROM boarding_reports WHERE uuid = ?', [$rep]));
        $portal = fn () => $this->as($this->parent)->get('/portal/children/' . $this->child['uuid'] . '/boarding');
        $this->assertStringNotContainsString('SECRET-RAPPORT-FICTIF', $portal()->body, 'validé mais non publié : invisible');
        $this->as($this->dirA)->post("/boarding/reports/$rep/publish", ['publish' => '1', 'reason' => '']);
        $this->assertNull($this->db->value('SELECT published_at FROM boarding_reports WHERE uuid = ?', [$rep]));
        $this->as($this->dirA)->post("/boarding/reports/$rep/publish", ['publish' => '1', 'reason' => 'Bilan mensuel relu']);
        $this->assertStringContainsString('SECRET-RAPPORT-FICTIF', $portal()->body);
        $this->as($this->dirA)->post("/boarding/reports/$rep/publish", ['publish' => '0', 'reason' => 'Erreur de période']);
        $this->assertStringNotContainsString('SECRET-RAPPORT-FICTIF', $portal()->body, 'retrait effectif');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM boarding_reports WHERE uuid = ? AND published_at IS NOT NULL", [$rep]));
        $this->assertGreaterThanOrEqual(4, (int) $this->db->value('SELECT COUNT(*) FROM boarding_report_log l JOIN boarding_reports r ON r.id = l.report_id WHERE r.uuid = ?', [$rep]));
    }

    public function testStaffPlanningAndActivitiesAreScoped(): void
    {
        $w = gmdate('Y-m-d', time() + 86400 * 2);
        $plan = fn (array $by, array $user, string $ant, string $date = '') => $this->as($by)->post('/boarding/staff', ['antenne' => $ant, 'user' => $user['uuid'], 'shift_date' => $date ?: $w, 'shift_type' => 'NUIT']);
        $this->assertSame(403, $plan($this->surv, $this->surv, $this->a['uuid'])->status, 'sans boarding.staff');
        $plan($this->dirB, $this->surv, $this->b['uuid']);
        $plan($this->dirB, $this->surv, $this->a['uuid']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts'), 'agent d\'une autre antenne / antenne hors périmètre');
        $plan($this->dirA, $this->compta, $this->a['uuid']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts'), 'agent non habilité à l\'internat');
        $plan($this->dirA, $this->surv, $this->a['uuid']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts'));
        $plan($this->dirA, $this->surv, $this->a['uuid']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts'), 'pas de doublon');
        $shift = (string) $this->db->value('SELECT uuid FROM boarding_staff_shifts LIMIT 1');
        $this->as($this->dirA)->post("/boarding/staff/$shift/status", ['status' => 'PRESENT']);
        $this->assertSame('PREVU', $this->db->value('SELECT status FROM boarding_staff_shifts WHERE uuid = ?', [$shift]), 'poste futur non pointable');
        $this->assertSame(404, $this->as($this->dirB)->post("/boarding/staff/$shift/status", ['status' => 'PRESENT'])->status);
        $plan($this->dirA, $this->surv, $this->a['uuid'], gmdate('Y-m-d'));
        $today = (string) $this->db->value('SELECT uuid FROM boarding_staff_shifts WHERE shift_date = ?', [gmdate('Y-m-d')]);
        $this->as($this->dirA)->post("/boarding/staff/$today/status", ['status' => 'PRESENT']);
        $this->assertSame('PRESENT', $this->db->value('SELECT status FROM boarding_staff_shifts WHERE uuid = ?', [$today]));
        $this->as($this->dirA)->post("/boarding/staff/$today/remove", []);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts WHERE uuid = ?', [$today]), 'un poste pointé ne se supprime pas');
        $this->as($this->dirA)->post("/boarding/staff/$shift/remove", []);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM boarding_staff_shifts WHERE uuid = ?', [$shift]));

        $act = ['activity_date' => $w, 'start_time' => '16:00', 'end_time' => '17:00', 'title' => 'Jeux de société'];
        $this->as($this->dirB)->post('/boarding/activities', $act + ['antenne' => $this->a['uuid']]);
        $this->assertSame(403, $this->as($this->surv)->post('/boarding/activities', $act + ['antenne' => $this->a['uuid']])->status);
        $this->as($this->dirA)->post('/boarding/activities', ['end_time' => '15:00'] + $act + ['antenne' => $this->a['uuid']]);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM boarding_activities'), 'hors périmètre ou horaire incohérent');
        $this->as($this->dirA)->post('/boarding/activities', $act + ['antenne' => $this->a['uuid']]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_activities'));
        $rs = $this->as($this->surv)->get('/boarding/activities', ['from' => $w]); $this->assertSame(200, $rs->status, $rs->body); $this->assertStringContainsString('Jeux de société', $rs->body);
        $this->assertStringNotContainsString('Jeux de société', $this->as($this->dirB)->get('/boarding/activities', ['from' => $w])->body);
        $uuid = (string) $this->db->value('SELECT uuid FROM boarding_activities');
        $this->assertSame(404, $this->as($this->dirB)->post("/boarding/activities/$uuid/cancel", [])->status);
    }

    public function testBillingForfaitAndPresenceDaysAreIdempotentAndMonthRuled(): void
    {
        $billing = $this->client()->app->c->get(BillingService::class);
        $svc = $this->client()->app->c->get(BoardingBillingService::class);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => 'BX-' . gmdate('Ymd'), 'start_date' => gmdate('Y-m-01', strtotime('-3 months')), 'end_date' => gmdate('Y-m-d', strtotime('+6 months')), 'is_current' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $year = (string) $this->db->value('SELECT uuid FROM school_years ORDER BY id DESC LIMIT 1');
        $c = $this->actor($this->compta);
        $forfait = $billing->createService($c, ['code' => 'INT_FORFAIT', 'label' => 'Internat forfait', 'category' => 'INTERNAT'], $this->req);
        $nuit = $billing->createService($c, ['code' => 'INT_NUIT', 'label' => 'Internat nuit', 'category' => 'INTERNAT'], $this->req);
        $billing->setTariff($c, $forfait, $year, $this->a['uuid'], '100000', $this->req);
        $billing->setTariff($c, $nuit, $year, $this->a['uuid'], '5000', $this->req);
        $payer = $billing->createPayer($c, ['antenne' => $this->a['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille bx'], $this->req);
        $adm = $this->admit();
        $this->db->update('boarding_admissions', ['start_date' => gmdate('Y-m-01', strtotime('first day of last month'))], ['uuid' => $adm]);

        $this->assertSame(403, $this->as($this->dirA)->get('/finance/boarding')->status, 'billing.manage requis');
        $this->assertSame(200, $this->as($this->compta)->get('/finance/boarding')->status);
        $cfg = fn (string $mode, string $service) => $this->as($this->compta)->post('/finance/boarding/configure', ['admission' => $adm, 'mode' => $mode, 'service' => $service, 'payer' => $payer, 'unit_price' => '']);
        $cfg('FORFAIT', $forfait);
        $this->assertSame('FORFAIT', $this->db->value('SELECT mode FROM boarding_billing'));

        $cur = gmdate('Y-m');
        $res = $svc->generate($c, $this->a['uuid'], $cur, $this->req);
        $this->assertSame(1, $res['lines']);
        $this->assertSame(100000, (int) $this->db->value('SELECT unit_price FROM boarding_billing_runs'));
        $res2 = $svc->generate($c, $this->a['uuid'], $cur, $this->req);
        $this->assertSame(0, $res2['lines'], 'idempotent');
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_billing_runs'));
        $this->assertSame('BROUILLON', $this->db->value('SELECT i.status FROM invoices i JOIN boarding_billing_runs r ON r.invoice_id = i.id'), 'jamais émise automatiquement');

        // jours de présence : mois courant refusé, mois écoulé facturé selon les nuits « présent »
        $last = gmdate('Y-m', strtotime('first day of last month'));
        $this->db->execute('DELETE FROM boarding_billing_runs'); // le forfait du mois courant occuperait sinon le créneau d'idempotence
        $cfg('JOURS', $nuit);
        $admId = (int) $this->db->value('SELECT id FROM boarding_admissions WHERE uuid = ?', [$adm]);
        $this->db->insert('boarding_nights', ['admission_id' => $admId, 'child_id' => $this->child['id'], 'antenne_id' => $this->a['id'], 'night_date' => gmdate('Y-m-d'), 'status' => 'PRESENT', 'recorded_by' => $this->surv['id'], 'recorded_at' => $now]);
        $res = $svc->generate($c, $this->a['uuid'], $cur, $this->req);
        $this->assertSame(0, $res['lines'], 'jours de présence : mois en cours non facturable');
        foreach (['02' => 'PRESENT', '03' => 'PRESENT', '04' => 'PRESENT', '05' => 'ABSENT', '06' => 'PERMISSION'] as $d => $st) {
            $this->db->insert('boarding_nights', ['admission_id' => $admId, 'child_id' => $this->child['id'], 'antenne_id' => $this->a['id'], 'night_date' => "$last-$d", 'status' => $st, 'recorded_by' => $this->surv['id'], 'recorded_at' => $now]);
        }
        $res = $svc->generate($c, $this->a['uuid'], $last, $this->req);
        $this->assertSame(1, $res['lines'], json_encode($res));
        $run = $this->db->one('SELECT * FROM boarding_billing_runs WHERE period = ?', [$last]);
        $this->assertSame([3, 5000], [(int) $run['quantity'], (int) $run['unit_price']]);
        $this->assertSame(0, $svc->generate($c, $this->a['uuid'], $last, $this->req)['lines']);
        // périmètre et futur
        $this->assertSame(403, $this->as($this->dirA)->post('/finance/boarding/generate', ['antenne' => $this->a['uuid'], 'period' => $last])->status);
        $this->expectException(ValidationException::class);
        $svc->generate($c, $this->a['uuid'], gmdate('Y-m', strtotime('+2 months')), $this->req);
    }

    public function testBillingScopeAndPayerCheck(): void
    {
        $billing = $this->client()->app->c->get(BillingService::class);
        $svc = $this->client()->app->c->get(BoardingBillingService::class);
        $comptaB = $this->makeUser('compta.b@bx.local', ['comptable'], ['BX_B'], self::MFA);
        $c = $this->actor($this->compta);
        $svcUuid = $billing->createService($c, ['code' => 'INT_X', 'label' => 'Internat X', 'category' => 'INTERNAT'], $this->req);
        $payerB = $billing->createPayer($this->actor($comptaB), ['antenne' => $this->b['uuid'], 'type' => 'FAMILLE', 'name' => 'Famille B'], $this->req);
        $adm = $this->admit();
        $this->as($this->compta)->post('/finance/boarding/configure', ['admission' => $adm, 'mode' => 'FORFAIT', 'service' => $svcUuid, 'payer' => $payerB]);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM boarding_billing'), 'payeur d\'une autre antenne refusé');
        $this->assertSame(404, $this->as($comptaB)->post('/finance/boarding/configure', ['admission' => $adm, 'mode' => 'FORFAIT', 'service' => $svcUuid, 'payer' => $payerB])->status);
        $this->expectException(ValidationException::class);
        $svc->generate($this->actor($comptaB), $this->a['uuid'], gmdate('Y-m'), $this->req);
    }
}
