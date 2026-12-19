<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\ReferenceService;

final class ReferenceController extends BaseController
{
    public function index(Request $r): Response
    {
        $svc = $this->c->get(ReferenceService::class);
        $entity = $r->params['entity'];
        $d = $svc->definition($entity);
        return $this->view('admin/reference/index', [
            'title' => $d['title'], 'entity' => $entity, 'd' => $d, 'rows' => $svc->list($entity, $this->actor($r)->scope),
            'tabs' => ReferenceService::definitions(),
        ]);
    }

    /** @return array<string,mixed> */
    private function formCtx(Request $r, string $entity): array
    {
        $svc = $this->c->get(ReferenceService::class);
        return [
            'entity' => $entity, 'd' => $svc->definition($entity),
            'antenneOptions' => $this->c->get(AntenneRepository::class)->listInScope($this->actor($r)->scope),
            'yearOptions' => $svc->schoolYears(),
        ];
    }

    public function create(Request $r): Response
    {
        $e = $r->params['entity'];
        $ctx = $this->formCtx($r, $e);
        return $this->view('admin/reference/form', $ctx + ['title' => 'Nouveau — ' . $ctx['d']['title'], 'row' => [], 'errors' => [], 'action' => "/admin/ref/$e"]);
    }

    public function store(Request $r): Response
    {
        $e = $r->params['entity'];
        try {
            $this->c->get(ReferenceService::class)->create($this->actor($r), $e, $r->post, $r);
        } catch (ValidationException $ex) {
            $ctx = $this->formCtx($r, $e);
            return $this->view('admin/reference/form', $ctx + ['title' => 'Nouveau — ' . $ctx['d']['title'], 'row' => $r->post, 'errors' => $ex->errors, 'action' => "/admin/ref/$e"], 422);
        }
        $this->flash('success', 'Enregistré.');
        return $this->redirect("/admin/ref/$e");
    }

    public function edit(Request $r): Response
    {
        $e = $r->params['entity'];
        $row = $this->c->get(ReferenceService::class)->find($e, $r->params['uuid'], $this->actor($r)->scope);
        $ctx = $this->formCtx($r, $e);
        return $this->view('admin/reference/form', $ctx + ['title' => 'Modifier — ' . $ctx['d']['title'], 'row' => $row, 'errors' => [], 'action' => "/admin/ref/$e/" . $row['uuid']]);
    }

    public function update(Request $r): Response
    {
        $e = $r->params['entity'];
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(ReferenceService::class)->update($this->actor($r), $e, $uuid, $r->post, $r);
        } catch (ValidationException $ex) {
            $ctx = $this->formCtx($r, $e);
            $row = $this->c->get(ReferenceService::class)->find($e, $uuid, $this->actor($r)->scope);
            return $this->view('admin/reference/form', $ctx + ['title' => 'Modifier — ' . $ctx['d']['title'], 'row' => $r->post + $row, 'errors' => $ex->errors, 'action' => "/admin/ref/$e/$uuid"], 422);
        }
        $this->flash('success', 'Enregistré.');
        return $this->redirect("/admin/ref/$e");
    }
}
