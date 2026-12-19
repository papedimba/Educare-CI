<?php
declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Services\Portal\InvitationService;

/** Activation d'un compte parent à partir d'un lien d'invitation à usage unique. */
final class ActivationController extends BaseController
{
    public function show(Request $r): Response
    {
        $inv = $this->c->get(InvitationService::class)->find($r->params['token']);
        if ($inv === null) {
            return $this->view('portal/activate', ['title' => 'Invitation', 'invalid' => true, 'errors' => [], 'inv' => null], 410, 'layout_auth');
        }
        return $this->view('portal/activate', ['title' => 'Créer votre espace parent', 'invalid' => false, 'errors' => [], 'inv' => $inv], 200, 'layout_auth');
    }

    public function activate(Request $r): Response
    {
        $svc = $this->c->get(InvitationService::class);
        $errors = $svc->activate($r->params['token'], (string) ($r->post['password'] ?? ''), (string) ($r->post['password_confirm'] ?? ''), $r);
        if ($errors === []) {
            $this->flash('success', 'Votre espace parent est créé. Connectez-vous. Nous vous recommandons d\'activer la double authentification.');
            return $this->redirect('/login');
        }
        $inv = $svc->find($r->params['token']);
        return $this->view('portal/activate', ['title' => 'Créer votre espace parent', 'invalid' => $inv === null, 'errors' => $errors, 'inv' => $inv], 422, 'layout_auth');
    }
}
