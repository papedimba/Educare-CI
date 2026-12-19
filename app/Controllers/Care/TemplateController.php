<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\AssessmentTemplateService;
use App\Services\TherapyService;

final class TemplateController extends BaseController
{
    private function svc(): AssessmentTemplateService
    {
        return $this->c->get(AssessmentTemplateService::class);
    }

    public function index(Request $r): Response
    {
        return $this->view('care/templates', ['title' => 'Modèles d\'évaluation', 'rows' => $this->svc()->all(), 'specialties' => TherapyService::SPECIALTIES]);
    }

    public function create(Request $r): Response
    {
        return $this->view('care/template_form', ['title' => 'Nouveau modèle', 't' => null, 'in' => [], 'errors' => [], 'action' => '/care/templates', 'specialties' => TherapyService::SPECIALTIES]);
    }

    public function store(Request $r): Response
    {
        try {
            $this->svc()->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('care/template_form', ['title' => 'Nouveau modèle', 't' => null, 'in' => $r->post, 'errors' => $e->errors, 'action' => '/care/templates', 'specialties' => TherapyService::SPECIALTIES], 422);
        }
        $this->flash('success', 'Modèle créé (version 1).');
        return $this->redirect('/care/templates');
    }

    public function edit(Request $r): Response
    {
        $t = $this->svc()->find($r->params['uuid']);
        $in = ['name' => $t['name'], 'specialty' => (string) $t['specialty'], 'items' => AssessmentTemplateService::itemsToText($t['items'])];
        return $this->view('care/template_form', ['title' => 'Modifier : ' . $t['name'] . ' (v' . $t['version'] . ')', 't' => $t, 'in' => $in, 'errors' => [], 'action' => '/care/templates/' . $t['uuid'], 'specialties' => TherapyService::SPECIALTIES]);
    }

    public function update(Request $r): Response
    {
        try {
            $this->svc()->newVersion($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            $t = $this->svc()->find($r->params['uuid']);
            return $this->view('care/template_form', ['title' => 'Modifier : ' . $t['name'], 't' => $t, 'in' => $r->post + ['name' => $t['name']], 'errors' => $e->errors, 'action' => '/care/templates/' . $t['uuid'], 'specialties' => TherapyService::SPECIALTIES], 422);
        }
        $this->flash('success', 'Nouvelle version créée ; l\'ancienne est retirée mais reste lisible dans les évaluations déjà rédigées.');
        return $this->redirect('/care/templates');
    }

    public function retire(Request $r): Response
    {
        try {
            $this->svc()->retire($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Modèle retiré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/care/templates');
    }
}
