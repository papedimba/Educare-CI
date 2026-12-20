<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Portal\NotificationService;

/** Historique des notifications et préférence de réception de l'utilisateur connecté (personnel ou parent). */
final class NotificationController extends BaseController
{
    private function layout(Request $r): string
    {
        return ($this->user($r)['user_type'] ?? 'STAFF') === 'GUARDIAN' ? 'layout_portal' : 'layout';
    }

    public function index(Request $r): Response
    {
        $uid = (int) $this->user($r)['id'];
        $n = $this->c->get(NotificationService::class);
        return $this->view('notifications', ['title' => 'Notifications', 'rows' => $n->inbox($uid, 100), 'email' => $n->emailEnabled($uid)], 200, $this->layout($r));
    }

    public function read(Request $r): Response
    {
        $this->c->get(NotificationService::class)->markAllRead((int) $this->user($r)['id']);
        return $this->redirect('/notifications');
    }

    public function preferences(Request $r): Response
    {
        $this->c->get(NotificationService::class)->setEmailEnabled((int) $this->user($r)['id'], $r->str('email') === '1');
        $this->flash('success', 'Préférence enregistrée.');
        return $this->redirect('/notifications');
    }
}
