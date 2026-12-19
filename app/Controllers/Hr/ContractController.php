<?php
declare(strict_types=1);

namespace App\Controllers\Hr;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\PayrollService;

final class ContractController extends BaseController
{
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(PayrollService::class);
        return $this->view('hr/contracts', [
            'title' => 'Contrats du personnel', 'contracts' => $svc->contracts($actor), 'types' => PayrollService::TYPES, 'canManage' => $actor->can('hr.manage'),
            'staff' => $actor->can('hr.manage') ? $svc->staffChoices($actor) : [],
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)),
        ]);
    }

    public function store(Request $r): Response
    {
        try {
            $this->c->get(PayrollService::class)->createContract($this->actor($r), $r->post, $r);
            $this->flash('success', 'Contrat enregistré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/hr/contracts');
    }

    public function end(Request $r): Response
    {
        try {
            $this->c->get(PayrollService::class)->endContract($this->actor($r), $r->params['uuid'], (string) ($r->post['end_date'] ?? ''), $r);
            $this->flash('success', 'Contrat terminé.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/hr/contracts');
    }
}
