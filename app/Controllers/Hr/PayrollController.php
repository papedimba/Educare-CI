<?php
declare(strict_types=1);

namespace App\Controllers\Hr;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\PayrollService;

final class PayrollController extends BaseController
{
    /** @param callable():mixed $fn */
    private function attempt(callable $fn, string $ok, string $back): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($back);
    }

    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('hr/payroll', [
            'title' => 'Paie', 'runs' => $this->c->get(PayrollService::class)->runs($actor), 'statuses' => PayrollService::STATUSES, 'canPrepare' => $actor->can('payroll.prepare'),
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)),
        ]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(PayrollService::class)->createRun($this->actor($r), (string) ($r->post['antenne'] ?? ''), (string) ($r->post['period'] ?? ''), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/hr/payroll');
        }
        return $this->redirect("/hr/payroll/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $run = $this->c->get(PayrollService::class)->showRun($actor, $r->params['uuid']);
        return $this->view('hr/payroll_show', [
            'title' => 'Paie ' . $run['period'], 'run' => $run, 'statuses' => PayrollService::STATUSES, 'canPrepare' => $actor->can('payroll.prepare'),
            'canValidate' => $actor->can('payroll.validate') && (int) $run['created_by'] !== $actor->id, 'canPay' => $actor->can('payroll.pay'),
        ]);
    }

    public function updateLine(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PayrollService::class)->updateLine($this->actor($r), $u, (int) $r->params['item'], $r->post, $r), 'Ligne mise à jour.', "/hr/payroll/$u");
    }

    public function validate(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PayrollService::class)->validate($this->actor($r), $u, $r), 'Paie validée et comptabilisée.', "/hr/payroll/$u");
    }

    public function pay(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PayrollService::class)->pay($this->actor($r), $u, (string) ($r->post['account'] ?? ''), $r), 'Salaires payés.', "/hr/payroll/$u");
    }
}
