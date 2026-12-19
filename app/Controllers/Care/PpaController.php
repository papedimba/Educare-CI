<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\ClinicalAccess;
use App\Services\PpaService;

final class PpaController extends CareController
{
    public function index(Request $r): Response
    {
        $ctx = $this->ctx($r);
        if (!in_array($ctx['mode'], [ClinicalAccess::MODE_TEAM, ClinicalAccess::MODE_SUPERVISE], true)) {
            throw \App\Exceptions\HttpException::notFound();
        }
        $actor = $this->actor($r);
        $this->c->get(ClinicalAccess::class)->logAccess($actor, (int) $ctx['child']['id'], 'ppa.view.' . $ctx['mode'], null, $r->ip());
        return $this->view('care/ppa', [
            'title' => 'Projet personnalisé (PPA)', 'ch' => $ctx['child'], 'versions' => $this->c->get(PpaService::class)->versions($ctx['child']),
            'team' => $ctx['mode'] === ClinicalAccess::MODE_TEAM, 'canCreate' => $actor->can('ppa.create'), 'canValidate' => $actor->can('ppa.validate'),
            'domains' => PpaService::DOMAINS, 'objStatus' => PpaService::OBJ_STATUS,
        ]);
    }

    private function run(Request $r, callable $fn, string $ok): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        try {
            $fn($actor, $child);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
        }
        return $this->redirect('/care/children/' . $child['uuid'] . '/ppa');
    }

    public function create(Request $r): Response
    {
        return $this->run($r, fn ($a, $c) => $this->c->get(PpaService::class)->createDraft($a, $c, $r->post, $r), 'Brouillon de PPA créé.');
    }

    public function addObjective(Request $r): Response
    {
        return $this->run($r, fn ($a, $c) => $this->c->get(PpaService::class)->addObjective($a, $c, $r->params['item'], $r->post, $r), 'Objectif ajouté.');
    }

    public function objectiveStatus(Request $r): Response
    {
        return $this->run($r, fn ($a, $c) => $this->c->get(PpaService::class)->setObjectiveStatus($a, $c, $r->params['item'], $r->params['obj'], $r->str('status'), $r), 'Statut de l\'objectif mis à jour.');
    }

    public function activate(Request $r): Response
    {
        return $this->run($r, fn ($a, $c) => $this->c->get(PpaService::class)->activate($a, $c, $r->params['item'], $r), 'PPA activé ; la version précédente est archivée.');
    }
}
