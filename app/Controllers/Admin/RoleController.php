<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\RoleRepository;
use App\Services\RoleService;

final class RoleController extends BaseController
{
    public function index(Request $r): Response
    {
        return $this->view('admin/roles/index', ['title' => 'Rôles', 'rows' => $this->c->get(RoleRepository::class)->all(), 'errors' => []]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(RoleService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('admin/roles/index', ['title' => 'Rôles', 'rows' => $this->c->get(RoleRepository::class)->all(), 'errors' => $e->errors], 422);
        }
        $this->flash('success', 'Rôle créé. Choisissez ses permissions.');
        return $this->redirect('/admin/roles/' . $uuid);
    }

    public function show(Request $r): Response
    {
        $repo = $this->c->get(RoleRepository::class);
        $role = $repo->findByUuid($r->params['uuid']) ?? throw HttpException::notFound();
        $grouped = [];
        foreach ($repo->allPermissions() as $p) {
            $grouped[explode('.', $p['code'])[0]][] = $p;
        }
        return $this->view('admin/roles/show', [
            'title' => 'Rôle : ' . $role['label'], 'role' => $role, 'grouped' => $grouped,
            'selected' => $repo->permissionCodes((int) $role['id']), 'readonly' => $role['code'] === 'super_admin',
        ]);
    }

    public function update(Request $r): Response
    {
        $this->c->get(RoleService::class)->setPermissions($this->actor($r), $r->params['uuid'], (array) ($r->post['permissions'] ?? []), $r);
        $this->flash('success', 'Permissions enregistrées.');
        return $this->redirect('/admin/roles/' . $r->params['uuid']);
    }
}
