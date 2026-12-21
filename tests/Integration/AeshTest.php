<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Aesh\AeshAssessmentService as Ass;
use App\Services\Aesh\AeshService;
use App\Services\Aesh\AeshTeachingService;
use App\Services\BillingService;
use Tests\TestCase;

/** Phase 7b : formation AESH. Données fictives (adultes). */
final class AeshTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dirA;
    private array $dirB;
    private array $trainer;
    private array $dual;
    private array $compta;
    private array $sec;
    private AeshService $svc;
    private AeshTeachingService $teach;
    private Ass $ass;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('AE_A');
        $this->b = $this->makeAntenne('AE_B');
        $this->dirA = $this->makeUser('dir.a@ae.local', ['directeur_antenne'], ['AE_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@ae.local', ['directeur_antenne'], ['AE_B'], self::MFA);
        $this->trainer = $this->makeUser('form@ae.local', ['formateur_aesh'], ['AE_A'], self::MFA);
        $this->dual = $this->makeUser('dual@ae.local', ['formateur_aesh', 'directeur_antenne'], ['AE_A'], self::MFA);
        $this->compta = $this->makeUser('compta@ae.local', ['comptable'], ['AE_A'], self::MFA);
        $this->sec = $this->makeUser('sec@ae.local', ['secretaire'], ['AE_A']);
        $c = $this->client()->app->c;
        $this->svc = $c->get(AeshService::class);
        $this->teach = $c->get(AeshTeachingService::class);
        $this->ass = $c->get(Ass::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
    }

    private function actor(array $u): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
    }

    private function fails(callable $fn, string $class = ValidationException::class): void
    {
        try {
            $fn();
            $this->fail('exception attendue');
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());
        }
    }

    private function cohort(int $capacity = 5, ?string $fee = null): string
    {
        return $this->svc->createCohort($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'name' => 'Vague ' . Uuid::v4(), 'start_date' => gmdate('Y-m-d', strtotime('-30 days')), 'end_date' => gmdate('Y-m-d', strtotime('+90 days')), 'capacity' => (string) $capacity, 'fee' => $fee ?? ''], $this->req);
    }

    private function candidate(string $name = 'KONE'): string
    {
        return $this->svc->createCandidate($this->actor($this->sec), ['antenne' => $this->a['uuid'], 'last_name' => $name, 'first_name' => 'Fictif', 'phone' => '+225 0100000000'], $this->req);
    }

    /** @return string uuid d'inscription admise */
    private function learner(string $cohort, string $name = 'KONE'): string
    {
        $e = $this->svc->apply($this->actor($this->dirA), $cohort, $this->candidate($name), $this->req);
        $this->svc->decide($this->actor($this->dirA), $e, true, '', $this->req);
        return $e;
    }

    public function testPermissionsAndScope(): void
    {
        $co = $this->cohort();
        $this->fails(fn () => $this->svc->createCohort($this->actor($this->trainer), ['antenne' => $this->a['uuid']], $this->req), HttpException::class);
        $this->fails(fn () => $this->svc->cohort($this->actor($this->dirB), $co), HttpException::class);
        $this->fails(fn () => $this->svc->createCohort($this->actor($this->dirB), ['antenne' => $this->a['uuid'], 'name' => 'X', 'start_date' => '2030-01-01', 'end_date' => '2030-02-01', 'capacity' => '5'], $this->req));
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get('/aesh/cohorts/' . $co)->status);
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get('/aesh/cohorts/' . $co)->status);
        $this->assertSame(403, $this->client()->loginAs($this->makeUser('nurse@ae.local', ['infirmier'], ['AE_A'], self::MFA))->get('/aesh')->status);
        $this->assertSame(403, $this->client()->loginAs($this->compta)->post('/aesh/cohorts', [])->status, 'lecture seule pour la comptabilité');
        $e = $this->learner($co);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get('/aesh/enrollments/' . $e)->status);
        $this->fails(fn () => $this->svc->apply($this->actor($this->dirA), $co, $this->candidate('DOUBLE') . 'x', $this->req));
    }

    public function testApplicationDecisionsAndCapacity(): void
    {
        $co = $this->cohort(1);
        $c1 = $this->candidate('UN');
        $c2 = $this->candidate('DEUX');
        $e1 = $this->svc->apply($this->actor($this->dirA), $co, $c1, $this->req);
        $this->fails(fn () => $this->svc->apply($this->actor($this->dirA), $co, $c1, $this->req));
        $e2 = $this->svc->apply($this->actor($this->dirA), $co, $c2, $this->req);
        $this->fails(fn () => $this->svc->decide($this->actor($this->dirA), $e2, false, 'ko', $this->req));
        $this->svc->decide($this->actor($this->dirA), $e1, true, '', $this->req);
        $this->fails(fn () => $this->svc->decide($this->actor($this->dirA), $e2, true, '', $this->req));
        $this->assertSame('CANDIDAT', $this->db->value('SELECT status FROM aesh_enrollments WHERE uuid = ?', [$e2]), 'capacité atteinte');
        $this->svc->decide($this->actor($this->dirA), $e2, false, 'Dossier incomplet', $this->req);
        $this->fails(fn () => $this->svc->decide($this->actor($this->dirA), $e1, false, 'Trop tard', $this->req));
        $this->fails(fn () => $this->svc->abandon($this->actor($this->dirA), $e1, 'x', $this->req));
        $this->svc->abandon($this->actor($this->dirA), $e1, 'Raison personnelle', $this->req);
        $this->assertSame('ABANDON', $this->db->value('SELECT status FROM aesh_enrollments WHERE uuid = ?', [$e1]));
    }

    public function testAttendanceRules(): void
    {
        $co = $this->cohort();
        $e = $this->learner($co);
        $pending = $this->svc->apply($this->actor($this->dirA), $co, $this->candidate('ATTENTE'), $this->req);
        $day = gmdate('Y-m-d');
        $this->fails(fn () => $this->teach->addSession($this->actor($this->dirA), $co, ['session_date' => '2000-01-01', 'start_time' => '08:00', 'end_time' => '10:00'], $this->req));
        $s = $this->teach->addSession($this->actor($this->dirA), $co, ['session_date' => $day, 'start_time' => '08:00', 'end_time' => '10:00'], $this->req);
        $this->fails(fn () => $this->teach->addSession($this->actor($this->dirA), $co, ['session_date' => $day, 'start_time' => '09:00', 'end_time' => '11:00'], $this->req));
        $future = $this->teach->addSession($this->actor($this->dirA), $co, ['session_date' => gmdate('Y-m-d', strtotime('+3 days')), 'start_time' => '08:00', 'end_time' => '10:00'], $this->req);
        $this->fails(fn () => $this->teach->record($this->actor($this->trainer), $future, [$e => 'PRESENT'], $this->req));
        $this->fails(fn () => $this->teach->record($this->actor($this->sec), $s, [$e => 'PRESENT'], $this->req), HttpException::class);
        $this->fails(fn () => $this->teach->record($this->actor($this->trainer), $s, [$pending => 'PRESENT'], $this->req));
        $this->fails(fn () => $this->teach->record($this->actor($this->trainer), $s, [$e => 'PEUT-ETRE'], $this->req));
        $this->assertSame(1, $this->teach->record($this->actor($this->trainer), $s, [$e => 'PRESENT'], $this->req));
        $this->teach->record($this->actor($this->trainer), $s, [$e => 'ABSENT'], $this->req);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM aesh_attendance'), 'une ligne par apprenant et séance');
        $this->fails(fn () => $this->teach->cancelSession($this->actor($this->dirA), $s, $this->req));
        $this->teach->cancelSession($this->actor($this->dirA), $future, $this->req);
        $this->assertSame(['present' => 0, 'total' => 1], $this->teach->attendanceSummary((int) $this->db->value('SELECT id FROM aesh_enrollments WHERE uuid = ?', [$e])));
    }

    public function testGradeArithmeticAndLocking(): void
    {
        $this->assertSame(1250, Ass::hundredths('12,5'));
        $this->assertSame(1205, Ass::hundredths('12.05'));
        $this->assertNull(Ass::hundredths('12.555'));
        $this->assertNull(Ass::hundredths('-1'));
        $this->assertSame(1500, Ass::on20(750, 10));   // 7,5/10 -> 15/20
        $this->assertSame(1333, Ass::on20(400, 6));    // 4/6 -> 13,33/20
        $co = $this->cohort();
        $e = $this->learner($co);
        $t = $this->actor($this->trainer);
        $a1 = $this->ass->addAssessment($t, $co, ['title' => 'Contrôle 1', 'kind' => 'CONTROLE', 'assess_date' => gmdate('Y-m-d'), 'max_score' => '20', 'weight' => '1'], $this->req);
        $a2 = $this->ass->addAssessment($t, $co, ['title' => 'Examen', 'kind' => 'EXAMEN', 'assess_date' => gmdate('Y-m-d'), 'max_score' => '10', 'weight' => '3'], $this->req);
        $this->fails(fn () => $this->ass->addAssessment($this->actor($this->sec), $co, ['title' => 'x'], $this->req), HttpException::class);
        $this->fails(fn () => $this->ass->saveGrades($t, $a1, [$e => '21'], $this->req));
        $this->fails(fn () => $this->ass->saveGrades($t, $a1, [$e => 'abc'], $this->req));
        $this->ass->saveGrades($t, $a1, [$e => '12'], $this->req);
        $this->ass->saveGrades($t, $a2, [$e => '7,5'], $this->req);
        $enr = $this->svc->enrollment($this->actor($this->dirA), $e);
        $s = $this->ass->summary($enr);
        $this->assertSame(1425, $s['average'], '(12*1 + 15*3) / 4 = 14,25');
        $this->assertContains('note de stage manquante', $s['blockers']);
    }

    private function completeLearner(string $co, string $e, string $ev = '14', string $df = '15', string $grade = '14'): void
    {
        $t = $this->actor($this->trainer);
        $a = $this->ass->addAssessment($t, $co, ['title' => 'Eval ' . Uuid::v4(), 'kind' => 'EXAMEN', 'assess_date' => gmdate('Y-m-d'), 'max_score' => '20', 'weight' => '1'], $this->req);
        $this->ass->saveGrades($t, $a, [$e => $grade], $this->req);
        $this->ass->addInternship($this->actor($this->dirA), $e, ['structure_name' => 'École fictive', 'start_date' => gmdate('Y-m-d', strtotime('-20 days')), 'end_date' => gmdate('Y-m-d', strtotime('-5 days'))], $this->req);
        $i = (string) $this->db->value('SELECT uuid FROM aesh_internships ORDER BY id DESC LIMIT 1');
        $this->ass->updateInternship($t, $i, ['status' => 'TERMINE', 'evaluation_score' => $ev, 'report_submitted_on' => gmdate('Y-m-d', strtotime('-4 days')), 'defense_date' => gmdate('Y-m-d', strtotime('-2 days')), 'defense_score' => $df], $this->req);
    }

    public function testResultNeedsSecondPersonAndLocksData(): void
    {
        $co = $this->cohort();
        $e = $this->learner($co);
        $t = $this->actor($this->trainer);
        $this->fails(fn () => $this->ass->propose($t, $e, $this->req)); // incalculable
        $this->completeLearner($co, $e);
        $dual = $this->actor($this->dual);
        $this->ass->propose($dual, $e, $this->req);
        $this->assertSame('REUSSI', $this->db->value('SELECT result FROM aesh_enrollments WHERE uuid = ?', [$e]));
        $this->fails(fn () => $this->ass->validate($t, $e, $this->req), HttpException::class);          // pas de droit de validation
        $this->fails(fn () => $this->ass->validate($dual, $e, $this->req), HttpException::class);       // proposé par lui-même
        try {
            $this->db->execute('UPDATE aesh_enrollments SET result_validated_by = result_proposed_by, result_validated_at = NOW() WHERE uuid = ?', [$e]);
            $this->fail('le CHECK SQL aurait dû refuser');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
        // une note modifiée invalide la proposition
        $a = (string) $this->db->value('SELECT uuid FROM aesh_assessments ORDER BY id LIMIT 1');
        $this->ass->saveGrades($t, $a, [$e => '5'], $this->req);
        $this->assertNull($this->db->value('SELECT result FROM aesh_enrollments WHERE uuid = ?', [$e]));
        $this->ass->saveGrades($t, $a, [$e => '14'], $this->req);
        $this->ass->propose($dual, $e, $this->req);
        $this->fails(fn () => $this->ass->issueCertificate($this->actor($this->dirA), $e, $this->req)); // pas encore validé
        $this->ass->validate($this->actor($this->dirA), $e, $this->req);
        $this->fails(fn () => $this->ass->saveGrades($t, $a, [$e => '20'], $this->req)); // verrouillé
        $this->fails(fn () => $this->svc->abandon($this->actor($this->dirA), $e, 'Trop tard', $this->req));
        $cert = $this->ass->issueCertificate($this->actor($this->dirA), $e, $this->req);
        $this->assertMatchesRegularExpression('/^ATT-AESH-\d{4}-0001$/', (string) $this->db->value('SELECT number FROM aesh_certificates WHERE uuid = ?', [$cert]));
        $this->fails(fn () => $this->ass->issueCertificate($this->actor($this->dirA), $e, $this->req));
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/aesh/certificates/$cert")->status);
        $this->assertStringContainsString('ATT-AESH-', $this->client()->loginAs($this->dirA)->get("/aesh/certificates/$cert")->body);
        $this->assertStringContainsString('print-signatures', $this->client()->loginAs($this->dirA)->get("/aesh/certificates/$cert")->body, 'zone de signature imprimable');
        $this->assertStringNotContainsString('(UTC)', $this->client()->loginAs($this->dirA)->get("/aesh/certificates/$cert")->body);
        $this->fails(fn () => $this->ass->revokeCertificate($this->actor($this->dirA), $cert, 'x', $this->req));
        $this->ass->revokeCertificate($this->actor($this->dirA), $cert, 'Erreur d\'identité', $this->req);
        $this->assertStringContainsString('RÉVOQUÉE', $this->client()->loginAs($this->dirA)->get("/aesh/certificates/$cert")->body);
    }

    public function testFailedLearnerGetsNoCertificate(): void
    {
        $co = $this->cohort();
        $e = $this->learner($co);
        $this->completeLearner($co, $e, '9', '15', '14'); // note de stage < 10
        $this->ass->propose($this->actor($this->trainer), $e, $this->req);
        $this->assertSame('AJOURNE', $this->db->value('SELECT result FROM aesh_enrollments WHERE uuid = ?', [$e]));
        $this->ass->validate($this->actor($this->dirA), $e, $this->req);
        $this->fails(fn () => $this->ass->issueCertificate($this->actor($this->dirA), $e, $this->req));
    }

    public function testBillingThroughCatalogAndMaterialLinks(): void
    {
        $billing = $this->client()->app->c->get(BillingService::class);
        $co = $this->cohort(5, '150000');
        $e = $this->learner($co);
        $c = $this->actor($this->compta);
        $svc = $billing->createService($c, ['code' => 'FORM_AESH', 'label' => 'Formation AESH', 'category' => 'FORMATION'], $this->req);
        $this->fails(fn () => $this->svc->bill($this->actor($this->dirA), $e, $svc, $this->req), HttpException::class);
        $this->assertSame(403, $this->client()->loginAs($this->dirA)->post("/aesh/enrollments/$e/bill", ['service' => $svc])->status, 'billing.manage requis');
        $a2 = $c;
        $inv = $this->svc->bill($a2, $e, $svc, $this->req);
        $this->assertSame(150000, (int) $this->db->value('SELECT total FROM invoices WHERE uuid = ?', [$inv]));
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM invoices WHERE uuid = ?', [$inv]));
        $this->fails(fn () => $this->svc->bill($a2, $e, $svc, $this->req));
        $this->assertStringContainsString('150', $this->client()->loginAs($this->dirA)->get("/aesh/enrollments/$e")->body);

        $d = $this->actor($this->dirA);
        foreach (['http://exemple.test/x', 'javascript:alert(1)', 'https://user:pw@exemple.test/', 'https://exemple.test/a b', 'ftp://x'] as $bad) {
            $this->fails(fn () => $this->svc->addMaterial($d, $co, 'Support', $bad, $this->req));
        }
        $this->svc->addMaterial($d, $co, 'Support', 'https://exemple.test/cours.pdf', $this->req);
        $this->assertStringContainsString('https://exemple.test/cours.pdf', $this->client()->loginAs($this->dirA)->get("/aesh/cohorts/$co")->body);
    }
}
