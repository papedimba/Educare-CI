<?php
declare(strict_types=1);

namespace App\Controllers\Aesh;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Aesh\AeshAssessmentService;
use App\Services\Aesh\AeshService;
use App\Services\Aesh\AeshTeachingService;

/** Formation AESH. Contrôleur fin : toutes les règles (permission, périmètre, états) sont dans les services. */
final class AeshController extends BaseController
{
    private function svc(): AeshService
    {
        return $this->c->get(AeshService::class);
    }

    private function teach(): AeshTeachingService
    {
        return $this->c->get(AeshTeachingService::class);
    }

    private function assess(): AeshAssessmentService
    {
        return $this->c->get(AeshAssessmentService::class);
    }

    private function go(Request $r, callable $fn, string $ok, string $to): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    /** @return list<array<string,mixed>> */
    private function antennes(Request $r): array
    {
        [$cond, $p] = $this->actor($r)->scope->sql('id');
        return $this->c->get(Database::class)->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p);
    }

    public function index(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('aesh/index', ['title' => 'Formation AESH', 'rows' => $this->svc()->cohorts($a), 'labels' => AeshService::COHORT_STATUSES, 'antennes' => $this->antennes($r), 'canManage' => $a->can('aesh.manage')]);
    }

    public function createCohort(Request $r): Response
    {
        try {
            $uuid = $this->svc()->createCohort($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/aesh');
        }
        $this->flash('success', 'Vague créée.');
        return $this->redirect("/aesh/cohorts/$uuid");
    }

    public function cohort(Request $r): Response
    {
        $a = $this->actor($r);
        $co = $this->svc()->cohort($a, $r->params['uuid']);
        return $this->view('aesh/cohort', [
            'title' => 'Vague — ' . $co['name'], 'co' => $co, 'enrollments' => $this->svc()->enrollments($a, $co), 'courses' => $this->teach()->courses($co), 'sessions' => $this->teach()->sessions($co),
            'assessments' => $this->assess()->assessments($co), 'materials' => $this->svc()->materials($co), 'candidates' => $a->can('aesh.manage') ? $this->svc()->candidates($a) : [], 'trainers' => $a->can('aesh.manage') ? $this->teach()->trainers($co) : [],
            'cohortLabels' => AeshService::COHORT_STATUSES, 'enrLabels' => AeshService::ENROLLMENT_STATUSES, 'kinds' => AeshAssessmentService::KINDS,
            'canManage' => $a->can('aesh.manage'), 'canTeach' => $a->can('aesh.teach'), 'canBill' => $a->can('billing.manage'),
            'services' => $a->can('billing.manage') ? $this->svc()->formationServices($a) : [],
        ]);
    }

    public function cohortStatus(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->setCohortStatus($this->actor($r), $r->params['uuid'], $r->str('status'), $r), 'Statut mis à jour.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    public function addCourse(Request $r): Response
    {
        return $this->go($r, fn () => $this->teach()->addCourse($this->actor($r), $r->params['uuid'], $r->post, $r), 'Cours ajouté.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    public function addSession(Request $r): Response
    {
        return $this->go($r, fn () => $this->teach()->addSession($this->actor($r), $r->params['uuid'], $r->post, $r), 'Séance planifiée.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    public function addAssessment(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->addAssessment($this->actor($r), $r->params['uuid'], $r->post, $r), 'Évaluation créée.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    public function addMaterial(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->addMaterial($this->actor($r), $r->params['uuid'], $r->str('title'), $r->str('url'), $r), 'Support ajouté.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    public function apply(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->apply($this->actor($r), $r->params['uuid'], $r->str('candidate'), $r), 'Candidature enregistrée.', '/aesh/cohorts/' . $r->params['uuid']);
    }

    // ---------- candidats ----------

    public function candidates(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('aesh/candidates', ['title' => 'Candidats AESH', 'q' => $r->str('q'), 'rows' => $this->svc()->candidates($a, $r->str('q')), 'antennes' => $this->antennes($r), 'canManage' => $a->can('aesh.manage')]);
    }

    public function createCandidate(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->createCandidate($this->actor($r), $r->post, $r), 'Candidat enregistré.', '/aesh/candidates');
    }

    // ---------- apprenants ----------

    public function learner(Request $r): Response
    {
        $a = $this->actor($r);
        $e = $this->svc()->enrollment($a, $r->params['uuid']);
        return $this->view('aesh/learner', [
            'title' => $e['first_name'] . ' ' . $e['last_name'], 'e' => $e, 'summary' => $this->assess()->summary($e), 'attendance' => $this->teach()->attendanceSummary((int) $e['id']), 'internships' => $this->assess()->internships((int) $e['id']),
            'enrLabels' => AeshService::ENROLLMENT_STATUSES, 'istatuses' => AeshAssessmentService::INTERNSHIP_STATUSES, 'certificate' => $this->c->get(Database::class)->one('SELECT uuid, number, revoked_at FROM aesh_certificates WHERE enrollment_id = ?', [$e['id']]),
            'services' => $a->can('billing.manage') ? $this->svc()->formationServices($a) : [], 'canManage' => $a->can('aesh.manage'), 'canTeach' => $a->can('aesh.teach'), 'canValidate' => $a->can('aesh.validate'), 'me' => $a->id,
        ]);
    }

    public function decide(Request $r): Response
    {
        $admit = $r->str('decision') === 'admit';
        return $this->go($r, fn () => $this->svc()->decide($this->actor($r), $r->params['uuid'], $admit, $r->str('reason'), $r), $admit ? 'Candidat admis.' : 'Candidature refusée.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function abandon(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->abandon($this->actor($r), $r->params['uuid'], $r->str('reason'), $r), 'Abandon enregistré.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function bill(Request $r): Response
    {
        return $this->go($r, fn () => $this->svc()->bill($this->actor($r), $r->params['uuid'], $r->str('service'), $r), 'Brouillon de facture créé.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function addInternship(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->addInternship($this->actor($r), $r->params['uuid'], $r->post, $r), 'Stage ajouté.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function updateInternship(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->updateInternship($this->actor($r), $r->params['uuid'], $r->post, $r), 'Stage mis à jour.', '/aesh/enrollments/' . $r->str('enrollment'));
    }

    public function propose(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->propose($this->actor($r), $r->params['uuid'], $r), 'Résultat calculé, en attente de validation.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function validate(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->validate($this->actor($r), $r->params['uuid'], $r), 'Résultat validé.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function issue(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->issueCertificate($this->actor($r), $r->params['uuid'], $r), 'Attestation délivrée.', '/aesh/enrollments/' . $r->params['uuid']);
    }

    public function certificate(Request $r): Response
    {
        return $this->view('aesh/certificate', ['title' => 'Attestation de formation AESH', 'c' => $this->assess()->certificate($this->actor($r), $r->params['uuid']), 'canValidate' => $this->actor($r)->can('aesh.validate')]);
    }

    public function revoke(Request $r): Response
    {
        $c = $this->assess()->certificate($this->actor($r), $r->params['uuid']);
        return $this->go($r, fn () => $this->assess()->revokeCertificate($this->actor($r), $r->params['uuid'], $r->str('reason'), $r), 'Attestation révoquée.', '/aesh/certificates/' . $c['uuid']);
    }

    // ---------- séances et notes ----------

    public function sessionSheet(Request $r): Response
    {
        $a = $this->actor($r);
        $s = $this->teach()->session($a, $r->params['uuid']);
        return $this->view('aesh/session', ['title' => 'Séance du ' . fr_day($s['session_date']), 's' => $s, 'rows' => $this->teach()->sheet($a, $s), 'labels' => AeshTeachingService::ATTENDANCE, 'canTeach' => $a->can('aesh.teach'), 'canManage' => $a->can('aesh.manage')]);
    }

    public function recordAttendance(Request $r): Response
    {
        return $this->go($r, fn () => $this->teach()->record($this->actor($r), $r->params['uuid'], (array) ($r->post['status'] ?? []), $r), 'Appel enregistré.', '/aesh/sessions/' . $r->params['uuid']);
    }

    public function cancelSession(Request $r): Response
    {
        $s = $this->teach()->session($this->actor($r), $r->params['uuid']);
        return $this->go($r, fn () => $this->teach()->cancelSession($this->actor($r), $r->params['uuid'], $r), 'Séance annulée.', '/aesh/cohorts/' . $s['cohort_uuid']);
    }

    public function assessment(Request $r): Response
    {
        $a = $this->actor($r);
        $x = $this->assess()->assessment($a, $r->params['uuid']);
        return $this->view('aesh/assessment', ['title' => $x['title'], 'x' => $x, 'rows' => $this->assess()->gradeSheet($x), 'canTeach' => $a->can('aesh.teach')]);
    }

    public function saveGrades(Request $r): Response
    {
        return $this->go($r, fn () => $this->assess()->saveGrades($this->actor($r), $r->params['uuid'], (array) ($r->post['score'] ?? []), $r), 'Notes enregistrées.', '/aesh/assessments/' . $r->params['uuid']);
    }
}
