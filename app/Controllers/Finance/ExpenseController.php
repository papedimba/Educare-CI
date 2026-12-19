<?php
declare(strict_types=1);

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\ExpenseService;

final class ExpenseController extends BaseController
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
        $svc = $this->c->get(ExpenseService::class);
        $status = (string) ($r->query['status'] ?? '');
        return $this->view('finance/expenses', [
            'title' => 'Dépenses', 'expenses' => $svc->list($actor, $status), 'status' => $status, 'statuses' => ExpenseService::STATUSES, 'categories' => ExpenseService::CATEGORIES,
            'suppliers' => $actor->can('expenses.create') ? $svc->suppliers($actor) : [],
        ]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(ExpenseService::class)->request($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/finance/expenses');
        }
        $this->flash('success', 'Dépense enregistrée, en attente d\'approbation.');
        return $this->redirect("/finance/expenses/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $e = $this->c->get(ExpenseService::class)->show($actor, $r->params['uuid']);
        return $this->view('finance/expense_show', [
            'title' => 'Dépense', 'e' => $e, 'statuses' => ExpenseService::STATUSES, 'categories' => ExpenseService::CATEGORIES,
            'canDecide' => $actor->can('expenses.approve') && (int) $e['requested_by'] !== $actor->id && $e['status'] === 'DEMANDEE', 'canPay' => $actor->can('expenses.pay'),
        ]);
    }

    public function approve(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(ExpenseService::class)->decide($this->actor($r), $u, true, '', $r), 'Dépense approuvée et comptabilisée.', "/finance/expenses/$u");
    }

    public function refuse(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(ExpenseService::class)->decide($this->actor($r), $u, false, (string) ($r->post['reason'] ?? ''), $r), 'Dépense refusée.', "/finance/expenses/$u");
    }

    public function pay(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(ExpenseService::class)->pay($this->actor($r), $u, $r->post, $r), 'Décaissement enregistré.', "/finance/expenses/$u");
    }

    public function suppliers(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('finance/suppliers', [
            'title' => 'Fournisseurs', 'suppliers' => $this->c->get(ExpenseService::class)->suppliers($actor),
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)),
        ]);
    }

    public function createSupplier(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(ExpenseService::class)->createSupplier($this->actor($r), $r->post, $r), 'Fournisseur enregistré.', '/finance/suppliers');
    }
}
