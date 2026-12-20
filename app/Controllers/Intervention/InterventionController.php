<?php
declare(strict_types=1);

namespace App\Controllers\Intervention;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Intervention\InterventionReportService;
use App\Services\Intervention\InterventionService;

/** Interventions scolaires. Contrôleur fin : permissions, périmètre, affectation et quatre yeux sont vérifiés dans les services. */
final class InterventionController extends BaseController
{
    private function svc(): InterventionService
    {
        return $this->c->get(InterventionService::class);
    }

    private function reports(): InterventionReportService
    {
        return $this->c->get(InterventionReportService::class);
    }

    private function go(callable $fn, string $ok, string $to): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function index(Request $r): Response
    {
        $a = $this->actor($r);
        $m = $a->can('intervention.manage');
        [$cond, $p] = $a->scope->sql('id');
        return $this->view('interventions/index', [
            'title' => 'Interventions scolaires', 'missions' => $this->svc()->missions($a), 'partners' => $this->svc()->partners($a), 'canManage' => $m,
            'kinds' => InterventionService::KINDS, 'statuses' => InterventionService::STATUSES, 'repStatuses' => InterventionReportService::STATUSES,
            'activePartners' => $m ? $this->svc()->activePartners($a) : [],
            'antennes' => $m ? $this->c->get(Database::class)->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p) : [],
        ]);
    }

    public function createPartner(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->createPartner($this->actor($r), $r->post, $r), 'Établissement partenaire créé.', '/interventions');
    }

    public function partnerStatus(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->setPartnerStatus($this->actor($r), $r->params['uuid'], $r->str('active') === '1', $r), 'Statut mis à jour.', '/interventions');
    }

    public function createMission(Request $r): Response
    {
        try {
            $uuid = $this->svc()->createMission($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/interventions');
        }
        $this->flash('success', 'Mission créée.');
        return $this->redirect("/interventions/missions/$uuid");
    }

    public function show(Request $r): Response
    {
        $a = $this->actor($r);
        $m = $this->svc()->mission($a, $r->params['uuid']);
        $planned = $m['status'] === 'PLANIFIEE';
        $manage = $a->can('intervention.manage') && $planned;
        $rep = $this->reports()->forMission($a, $m);
        $staffMember = $this->svc()->isStaff($a->id, (int) $m['id']);
        return $this->view('interventions/mission', [
            'title' => 'Mission — ' . $m['title'], 'm' => $m, 'staff' => $this->svc()->staff($m), 'children' => $this->svc()->children($m), 'report' => $rep,
            'fields' => InterventionReportService::FIELDS, 'repStatuses' => InterventionReportService::STATUSES, 'statuses' => InterventionService::STATUSES,
            'staffCandidates' => $manage ? $this->svc()->staffCandidates($m) : [], 'childCandidates' => $manage ? $this->svc()->childCandidates($m) : [],
            'canManage' => $manage,
            'canDone' => $a->can('intervention.report') && $staffMember && $planned && $m['mission_date'] <= gmdate('Y-m-d'),
            'canWrite' => $a->can('intervention.report') && $staffMember && $m['status'] === 'REALISEE' && ($rep === null || ($rep['is_author'] && $rep['status'] === 'BROUILLON')),
            'canShare' => $a->can('intervention.share') && $rep !== null && $rep['status'] === 'VALIDE',
            'canReview' => $a->can('intervention.validate') && $rep !== null && $rep['status'] === 'SOUMIS' && !$rep['is_author'],
        ]);
    }

    public function assignStaff(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->assignStaff($this->actor($r), $r->params['uuid'], $r->str('user'), $r), 'Intervenant affecté.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function addChild(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->addChild($this->actor($r), $r->params['uuid'], $r->str('child'), $r), 'Enfant ajouté.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function cancel(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->cancel($this->actor($r), $r->params['uuid'], $r), 'Mission annulée.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function done(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->markDone($this->actor($r), $r->params['uuid'], $r), 'Mission clôturée : vous pouvez rédiger le rapport.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function saveReport(Request $r): Response
    {
        return $this->go(fn () => $this->reports()->save($this->actor($r), $r->params['uuid'], $r->post, $r), 'Brouillon enregistré.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function submitReport(Request $r): Response
    {
        return $this->go(fn () => $this->reports()->submit($this->actor($r), $r->params['uuid'], $r), 'Rapport soumis à relecture.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function validateReport(Request $r): Response
    {
        return $this->go(fn () => $this->reports()->validate($this->actor($r), $r->params['uuid'], $r), 'Rapport validé.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function shareReport(Request $r): Response
    {
        $share = $r->str('share') === '1';
        return $this->go(fn () => $this->reports()->share($this->actor($r), $r->params['uuid'], $share, $r->str('reason'), $r), $share ? 'Rapport partagé aux parents des enfants concernés.' : 'Partage retiré.', '/interventions/missions/' . $r->params['uuid']);
    }

    public function returnReport(Request $r): Response
    {
        return $this->go(fn () => $this->reports()->sendBack($this->actor($r), $r->params['uuid'], $r->str('reason'), $r), 'Rapport renvoyé à son auteur.', '/interventions/missions/' . $r->params['uuid']);
    }
}
