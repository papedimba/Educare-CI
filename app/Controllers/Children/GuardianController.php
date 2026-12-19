<?php
declare(strict_types=1);

namespace App\Controllers\Children;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\GuardianService;

final class GuardianController extends BaseController
{
    private function back(string $uuid): Response
    {
        return $this->redirect("/children/$uuid");
    }

    public function add(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(GuardianService::class)->addNew($this->actor($r), $uuid, $r->post, $r);
            $this->flash('success', 'Responsable ajouté.');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->back($uuid);
    }

    public function linkExisting(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(GuardianService::class)->linkExisting($this->actor($r), $uuid, $r->str('guardian'), $r->post, $r);
            $this->flash('success', 'Responsable lié à l\'enfant.');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->back($uuid);
    }

    private function formView(Request $r, array $ctx, array $errors, array $input, int $status = 200): Response
    {
        $svc = $this->c->get(GuardianService::class);
        return $this->view('children/guardian_form', [
            'title' => 'Responsable légal : ' . $ctx['link']['first_name'] . ' ' . $ctx['link']['last_name'], 'ch' => $ctx['child'], 'g' => $input + $ctx['link'],
            'errors' => $errors, 'perms' => $svc->permissionsOf((int) $ctx['link']['id']), 'portalPerms' => GuardianService::PORTAL_PERMISSIONS,
            'relationships' => GuardianService::RELATIONSHIPS,
        ], $status);
    }

    public function edit(Request $r): Response
    {
        $ctx = $this->c->get(GuardianService::class)->findLink($this->actor($r), $r->params['uuid'], $r->params['item']);
        return $this->formView($r, $ctx, [], []);
    }

    public function update(Request $r): Response
    {
        $svc = $this->c->get(GuardianService::class);
        $uuid = $r->params['uuid'];
        $in = $r->post + ['permissions_submitted' => '1'];
        try {
            $svc->updateLink($this->actor($r), $uuid, $r->params['item'], $in, $r);
        } catch (ValidationException $e) {
            return $this->formView($r, $svc->findLink($this->actor($r), $uuid, $r->params['item']), $e->errors, $r->post, 422);
        }
        $this->flash('success', 'Responsable mis à jour.');
        return $this->back($uuid);
    }

    public function end(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(GuardianService::class)->endLink($this->actor($r), $uuid, $r->params['item'], $r->str('reason'), $r);
            $this->flash('success', 'Lien clos (l\'historique est conservé).');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->back($uuid);
    }

    public function addContact(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(GuardianService::class)->addEmergencyContact($this->actor($r), $uuid, $r->post, $r);
            $this->flash('success', 'Contact d\'urgence ajouté.');
        } catch (ValidationException $e) {
            $this->flash('danger', ChildController::firstError($e));
        }
        return $this->back($uuid);
    }

    public function deleteContact(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        $this->c->get(GuardianService::class)->deleteEmergencyContact($this->actor($r), $uuid, $r->params['item'], $r);
        $this->flash('success', 'Contact supprimé.');
        return $this->back($uuid);
    }
}
