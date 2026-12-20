<?php
declare(strict_types=1);

namespace App\Controllers\Boarding;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Boarding\BoardingService;

final class BoardingController extends BaseController
{
    private function svc(): BoardingService
    {
        return $this->c->get(BoardingService::class);
    }

    public function index(Request $r): Response
    {
        $status = $r->str('status') === 'ENDED' ? 'ENDED' : 'ACTIVE';
        $a = $this->actor($r);
        return $this->view('boarding/index', ['title' => 'Internat', 'rows' => $this->svc()->admissions($a, $status), 'status' => $status, 'canManage' => $a->can('boarding.manage'), 'canLog' => $a->can('boarding.log')]);
    }

    public function admitForm(Request $r): Response
    {
        $q = $r->str('q');
        return $this->view('boarding/admit', ['title' => 'Admettre un enfant à l\'internat', 'q' => $q, 'candidates' => $this->svc()->candidates($this->actor($r), $q), 'errors' => [], 'in' => ['start_date' => gmdate('Y-m-d')]]);
    }

    public function admit(Request $r): Response
    {
        try {
            $uuid = $this->svc()->admit($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('boarding/admit', ['title' => 'Admettre un enfant à l\'internat', 'q' => $r->str('q'), 'candidates' => [], 'errors' => $e->errors, 'in' => $r->post], 422);
        }
        $this->flash('success', 'Enfant admis à l\'internat.');
        return $this->redirect("/boarding/admissions/$uuid");
    }

    private function showView(Request $r, array $errors = [], array $in = [], int $status = 200): Response
    {
        $a = $this->actor($r);
        $adm = $this->svc()->find($a, $r->params['uuid']);
        return $this->view('boarding/show', [
            'title' => 'Internat — ' . $adm['first_name'] . ' ' . $adm['last_name'], 'adm' => $adm, 'entries' => $this->svc()->entries($a, $adm, $r), 'nights' => $this->svc()->nights($adm),
            'kinds' => BoardingService::KINDS, 'nightLabels' => BoardingService::NIGHTS, 'errors' => $errors, 'in' => $in,
            'canLog' => $a->can('boarding.log') && $adm['status'] === 'ACTIVE', 'canHealth' => $a->can('boarding.health'), 'canManage' => $a->can('boarding.manage') && $adm['status'] === 'ACTIVE', 'canShare' => $a->can('boarding.share'),
        ], $status);
    }

    public function show(Request $r): Response
    {
        return $this->showView($r);
    }

    public function addEntry(Request $r): Response
    {
        try {
            $this->svc()->addEntry($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            return $this->showView($r, $e->errors, $r->post, 422);
        }
        $this->flash('success', 'Entrée enregistrée.');
        return $this->redirect('/boarding/admissions/' . $r->params['uuid']);
    }

    public function end(Request $r): Response
    {
        try {
            $this->svc()->end($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            return $this->showView($r, $e->errors, $r->post, 422);
        }
        $this->flash('success', 'Admission clôturée.');
        return $this->redirect('/boarding/admissions/' . $r->params['uuid']);
    }

    public function share(Request $r): Response
    {
        $back = '/boarding/admissions/' . $r->str('admission');
        try {
            $this->svc()->setShare($this->actor($r), $r->params['uuid'], $r->str('share') === '1', $r->str('reason'), $r);
            $this->flash('success', $r->str('share') === '1' ? 'Entrée partagée aux parents.' : 'Partage retiré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($back);
    }

    public function nights(Request $r): Response
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $r->str('date')) === 1 ? $r->str('date') : gmdate('Y-m-d');
        return $this->view('boarding/nights', ['title' => 'Appel du soir', 'date' => $date, 'rows' => $this->svc()->nightSheet($this->actor($r), $date), 'labels' => BoardingService::NIGHTS, 'canLog' => $this->actor($r)->can('boarding.log')]);
    }

    public function saveNights(Request $r): Response
    {
        try {
            $n = $this->svc()->recordNights($this->actor($r), $r->str('date'), (array) ($r->post['status'] ?? []), $r);
            $this->flash('success', "$n présence(s) de nuit enregistrée(s).");
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/boarding/nights?date=' . rawurlencode($r->str('date')));
    }
}
