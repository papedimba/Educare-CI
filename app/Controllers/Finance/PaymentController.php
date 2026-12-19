<?php
declare(strict_types=1);

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\BillingService;
use App\Services\PaymentService;

final class PaymentController extends BaseController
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
        $svc = $this->c->get(PaymentService::class);
        $status = (string) ($r->query['status'] ?? '');
        return $this->view('finance/payments', [
            'title' => 'Encaissements', 'payments' => $svc->list($actor, $status), 'status' => $status, 'methods' => PaymentService::METHODS,
            'payers' => $actor->can('payments.receive') ? $this->c->get(BillingService::class)->payers($actor) : [], 'accounts' => $svc->accounts($actor),
            'refunds' => $actor->can('payments.refund.approve') ? $svc->pendingRefundList($actor) : [],
        ]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(PaymentService::class)->record($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/finance/payments');
        }
        $this->flash('success', 'Paiement enregistré.');
        return $this->redirect("/finance/payments/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('finance/payment_show', [
            'title' => 'Paiement', 'p' => $this->c->get(PaymentService::class)->show($actor, $r->params['uuid']), 'methods' => PaymentService::METHODS,
            'canReceive' => $actor->can('payments.receive'), 'canRefund' => $actor->can('payments.refund.request'),
        ]);
    }

    public function confirm(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->confirm($this->actor($r), $u, $r), 'Paiement traité.', "/finance/payments/$u");
    }

    public function cancel(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->cancelPending($this->actor($r), $u, $r), 'Paiement annulé.', "/finance/payments/$u");
    }

    public function allocate(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->allocate($this->actor($r), $u, (string) ($r->post['invoice'] ?? ''), (string) ($r->post['amount'] ?? ''), $r), 'Montant affecté à la facture.', "/finance/payments/$u");
    }

    public function requestRefund(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->requestRefund($this->actor($r), $u, $r->post, $r), 'Demande de remboursement transmise pour validation.', "/finance/payments/$u");
    }

    public function approveRefund(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->decideRefund($this->actor($r), $r->params['uuid'], true, $r), 'Remboursement versé.', '/finance/payments');
    }

    public function refuseRefund(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->decideRefund($this->actor($r), $r->params['uuid'], false, $r), 'Remboursement refusé.', '/finance/payments');
    }

    public function accounts(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('finance/accounts', [
            'title' => 'Comptes financiers', 'accounts' => $this->c->get(PaymentService::class)->accounts($actor), 'types' => PaymentService::ACCOUNT_TYPES,
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)),
        ]);
    }

    public function createAccount(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(PaymentService::class)->createAccount($this->actor($r), $r->post, $r), 'Compte financier créé.', '/finance/accounts');
    }
}
