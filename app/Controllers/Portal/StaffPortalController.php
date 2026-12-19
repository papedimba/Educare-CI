<?php
declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Portal\InvitationService;
use App\Services\Portal\MessagingService;
use App\Services\Portal\PortalRequestService;

/** Côté établissement : invitations, demandes et messagerie des parents (périmètre antenne de l'enfant). */
final class StaffPortalController extends BaseController
{
    public function invite(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(InvitationService::class)->invite($this->actor($r), $uuid, $r->params['item'], $r);
            $this->flash('success', 'Invitation envoyée par e-mail (lien à usage unique, valable ' . InvitationService::TTL_HOURS . ' h).');
        } catch (ValidationException $e) {
            $this->flash('danger', (string) (array_values($e->errors)[0] ?? 'Invitation impossible.'));
        }
        return $this->redirect("/children/$uuid");
    }

    public function requests(Request $r): Response
    {
        $status = $r->str('status');
        return $this->view('portal/staff_requests', [
            'title' => 'Demandes des parents', 'rows' => $this->c->get(PortalRequestService::class)->inbox($this->actor($r), $status === '' ? null : $status),
            'kinds' => PortalRequestService::KINDS, 'statuses' => PortalRequestService::STATUSES, 'status' => $status,
        ]);
    }

    public function showRequest(Request $r, array $errors = [], int $code = 200): Response
    {
        return $this->view('portal/staff_request', [
            'title' => 'Demande d\'un parent', 'req' => $this->c->get(PortalRequestService::class)->showForStaff($this->actor($r), $r->params['item']),
            'kinds' => PortalRequestService::KINDS, 'statuses' => PortalRequestService::STATUSES, 'errors' => $errors,
        ], $code);
    }

    public function handleRequest(Request $r): Response
    {
        try {
            $this->c->get(PortalRequestService::class)->handle($this->actor($r), $r->params['item'], $r->str('status'), $r->str('response'), $r);
            $this->flash('success', 'Demande mise à jour ; le parent est notifié.');
            return $this->redirect('/portal-admin/requests');
        } catch (ValidationException $e) {
            return $this->showRequest($r, $e->errors, 422);
        }
    }

    public function inbox(Request $r): Response
    {
        return $this->view('portal/staff_messages', [
            'title' => 'Messagerie des parents', 'threads' => $this->c->get(MessagingService::class)->inbox($this->actor($r), $r->str('all') !== '1'),
            'services' => MessagingService::SERVICES, 'all' => $r->str('all') === '1',
        ]);
    }

    public function thread(Request $r, array $errors = [], int $code = 200): Response
    {
        $svc = $this->c->get(MessagingService::class);
        $t = $svc->threadForStaff($this->actor($r), $r->params['item']);
        return $this->view('portal/staff_thread', ['title' => $t['subject'], 'thread' => $t, 'messages' => $svc->messages($t, 'STAFF'), 'services' => MessagingService::SERVICES, 'errors' => $errors], $code);
    }

    public function reply(Request $r): Response
    {
        $svc = $this->c->get(MessagingService::class);
        $t = $svc->threadForStaff($this->actor($r), $r->params['item']);
        try {
            $svc->staffReply($this->actor($r), $t, (string) ($r->post['body'] ?? ''), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', (string) (array_values($e->errors)[0] ?? 'Message invalide.'));
        }
        return $this->redirect('/portal-admin/messages/' . $t['uuid']);
    }

    public function close(Request $r): Response
    {
        $svc = $this->c->get(MessagingService::class);
        $svc->close($this->actor($r), $svc->threadForStaff($this->actor($r), $r->params['item']), $r);
        $this->flash('success', 'Fil clos.');
        return $this->redirect('/portal-admin/messages');
    }
}
