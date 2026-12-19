<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\Actor;
use App\Services\UserService;

final class UserController extends BaseController
{
    private const PER_PAGE = 25;

    public function index(Request $r): Response
    {
        $page = max(1, (int) $r->input('page', 1));
        $q = $r->str('q');
        $res = $this->c->get(UserRepository::class)->search($this->actor($r)->scope, $q, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        return $this->view('admin/users/index', [
            'title' => 'Utilisateurs', 'rows' => $res['rows'], 'q' => $q, 'page' => $page,
            'pages' => (int) max(1, ceil($res['total'] / self::PER_PAGE)), 'total' => $res['total'],
        ]);
    }

    /** @return array<string,mixed> */
    private function formData(Actor $actor): array
    {
        $roles = array_values(array_filter(
            $this->c->get(RoleRepository::class)->all(),
            fn ($role) => $role['user_type'] === 'STAFF' && $actor->hasAll($this->c->get(RoleRepository::class)->permissionCodes((int) $role['id']))
        ));
        return ['roleOptions' => $roles, 'antenneOptions' => $this->c->get(AntenneRepository::class)->listInScope($actor->scope), 'canAll' => $actor->scope->isAll()];
    }

    public function create(Request $r): Response
    {
        return $this->view('admin/users/form', $this->formData($this->actor($r)) + [
            'title' => 'Nouvel utilisateur', 'u' => [], 'errors' => [], 'action' => '/admin/users', 'selRoles' => [], 'selAntennes' => [], 'self' => false,
        ]);
    }

    public function store(Request $r): Response
    {
        $actor = $this->actor($r);
        try {
            $res = $this->c->get(UserService::class)->create($actor, $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('admin/users/form', $this->formData($actor) + [
                'title' => 'Nouvel utilisateur', 'u' => $r->post, 'errors' => $e->errors, 'action' => '/admin/users',
                'selRoles' => (array) ($r->post['roles'] ?? []), 'selAntennes' => (array) ($r->post['antennes'] ?? []), 'self' => false,
            ], 422);
        }
        return $this->view('admin/users/created', [
            'title' => 'Utilisateur créé', 'email' => mb_strtolower($r->str('email')), 'password' => $res['temporary_password'], 'uuid' => $res['uuid'],
        ]);
    }

    public function edit(Request $r): Response
    {
        $actor = $this->actor($r);
        $u = $this->c->get(UserService::class)->manageable($actor, $r->params['uuid']);
        $users = $this->c->get(UserRepository::class);
        return $this->view('admin/users/form', $this->formData($actor) + [
            'title' => 'Modifier l\'utilisateur', 'u' => $u, 'errors' => [], 'action' => '/admin/users/' . $u['uuid'],
            'selRoles' => array_column($users->rolesOf((int) $u['id']), 'uuid'),
            'selAntennes' => array_map(static fn ($a) => $a['antenne_id'] === null ? 'ALL' : $a['uuid'], $users->antennesOf((int) $u['id'])),
            'self' => (int) $u['id'] === $actor->id,
        ]);
    }

    public function update(Request $r): Response
    {
        $actor = $this->actor($r);
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(UserService::class)->update($actor, $uuid, $r->post, $r);
        } catch (ValidationException $e) {
            $u = $this->c->get(UserService::class)->manageable($actor, $uuid);
            return $this->view('admin/users/form', $this->formData($actor) + [
                'title' => 'Modifier l\'utilisateur', 'u' => $r->post + $u, 'errors' => $e->errors, 'action' => '/admin/users/' . $uuid,
                'selRoles' => (array) ($r->post['roles'] ?? []), 'selAntennes' => (array) ($r->post['antennes'] ?? []), 'self' => (int) $u['id'] === $actor->id,
            ], 422);
        }
        $this->flash('success', 'Utilisateur mis à jour.');
        return $this->redirect('/admin/users');
    }

    public function resetPassword(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        $temp = $this->c->get(UserService::class)->resetPassword($this->actor($r), $uuid, $r);
        $u = $this->c->get(UserService::class)->manageable($this->actor($r), $uuid);
        return $this->view('admin/users/created', ['title' => 'Mot de passe réinitialisé', 'email' => $u['email'], 'password' => $temp, 'uuid' => $uuid]);
    }

    public function resetMfa(Request $r): Response
    {
        $this->c->get(UserService::class)->resetMfa($this->actor($r), $r->params['uuid'], $r);
        $this->flash('success', 'Vérification en deux étapes réinitialisée.');
        return $this->redirect('/admin/users/' . $r->params['uuid']);
    }
}
