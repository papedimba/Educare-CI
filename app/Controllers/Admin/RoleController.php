<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\RoleRepository;
use App\Services\Auth\AuthService;
use App\Services\RoleService;

final class RoleController extends BaseController
{
    public function index(Request $r): Response
    {
        return $this->view('admin/roles/index', $this->listData($r, []));
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(RoleService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('admin/roles/index', $this->listData($r, $e->errors), 422);
        }
        $this->flash('success', 'Rôle créé. Choisissez ses permissions.');
        return $this->redirect('/admin/roles/' . $uuid);
    }

    /** Double authentification des administrateurs : réservé à qui détient tous les droits, avec confirmation du mot de passe. */
    public function adminMfa(Request $r): Response
    {
        if (!$this->holdsEverything($r)) {
            throw HttpException::forbidden();
        }
        $auth = $this->c->get(AuthService::class);
        if (!$auth->confirmPassword($this->user($r), (string) $r->input('password', ''), $r)) {
            $this->flash('danger', 'Mot de passe incorrect (ou trop d\'essais : patientez).');
            return $this->redirect('/admin/roles');
        }
        $required = $r->str('required') === '1';
        $auth->setAdminMfa($required, $this->actor($r)->id);
        $this->flash('success', $required ? 'Double authentification de nouveau obligatoire pour les administrateurs.' : 'Double authentification désactivée pour les administrateurs.');
        return $this->redirect('/admin/roles');
    }

    private function holdsEverything(Request $r): bool
    {
        return $this->actor($r)->hasAll(array_column($this->c->get(RoleRepository::class)->allPermissions(), 'code'));
    }

    /** @param array<string,string> $errors @return array<string,mixed> */
    private function listData(Request $r, array $errors): array
    {
        return ['title' => 'Rôles', 'rows' => $this->c->get(RoleRepository::class)->all(), 'errors' => $errors,
            'canMfa' => $this->holdsEverything($r), 'mfaRequired' => $this->c->get(AuthService::class)->adminMfaRequired()];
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
