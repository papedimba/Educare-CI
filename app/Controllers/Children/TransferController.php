<?php
declare(strict_types=1);

namespace App\Controllers\Children;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\TransferService;

final class TransferController extends BaseController
{
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(TransferService::class);
        return $this->view('children/transfers', [
            'title' => 'Transferts entre antennes',
            'incoming' => $actor->can('children.transfer.approve') ? $svc->pendingForApproval($actor) : [],
            'outgoing' => $actor->can('children.transfer.request') ? $svc->pendingFromScope($actor) : [],
            'me' => $actor->id,
        ]);
    }

    public function request(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(TransferService::class)->request($this->actor($r), $uuid, $r->str('to_antenne'), $r->str('reason'), $r);
            $this->flash('success', 'Demande de transfert envoyée à l\'antenne d\'accueil.');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->redirect("/children/$uuid");
    }

    private function decide(Request $r, string $kind): Response
    {
        $svc = $this->c->get(TransferService::class);
        $id = $r->params['item'];
        try {
            match ($kind) {
                'approve' => $svc->approve($this->actor($r), $id, $r->str('note'), $r),
                'reject' => $svc->reject($this->actor($r), $id, $r->str('note'), false, $r),
                'cancel' => $svc->reject($this->actor($r), $id, $r->str('note'), true, $r),
            };
            $this->flash('success', ['approve' => 'Transfert approuvé.', 'reject' => 'Transfert refusé.', 'cancel' => 'Demande annulée.'][$kind]);
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->redirect('/children/transfers');
    }

    public function approve(Request $r): Response { return $this->decide($r, 'approve'); }
    public function reject(Request $r): Response { return $this->decide($r, 'reject'); }
    public function cancel(Request $r): Response { return $this->decide($r, 'cancel'); }
}
