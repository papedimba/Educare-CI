<?php
declare(strict_types=1);

use App\Controllers\Admin\AntenneController;
use App\Controllers\Admin\AuditController;
use App\Controllers\Admin\ReferenceController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\UserController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Core\Router;

return static function (Router $r): void {
    // Public
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
    $r->get('/mfa', [AuthController::class, 'showMfa']);
    $r->post('/mfa', [AuthController::class, 'verifyMfa']);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/password/forgot', [AuthController::class, 'showForgot']);
    $r->post('/password/forgot', [AuthController::class, 'forgot']);
    $r->get('/password/reset/{token}', [AuthController::class, 'showReset']);
    $r->post('/password/reset/{token}', [AuthController::class, 'reset']);

    // Authentifié
    $r->get('/', [DashboardController::class, 'index'], ['auth']);
    $r->get('/mfa/setup', [AuthController::class, 'showMfaSetup'], ['auth']);
    $r->post('/mfa/setup', [AuthController::class, 'confirmMfaSetup'], ['auth']);
    $r->get('/password/change', [AuthController::class, 'showChangePassword'], ['auth']);
    $r->post('/password/change', [AuthController::class, 'changePassword'], ['auth']);

    // Administration
    $r->get('/admin/antennes', [AntenneController::class, 'index'], ['auth', 'perm:admin.antennes.view']);
    $r->get('/admin/antennes/new', [AntenneController::class, 'create'], ['auth', 'perm:admin.antennes.create']);
    $r->post('/admin/antennes', [AntenneController::class, 'store'], ['auth', 'perm:admin.antennes.create']);
    $r->get('/admin/antennes/{uuid}', [AntenneController::class, 'edit'], ['auth', 'perm:admin.antennes.update']);
    $r->post('/admin/antennes/{uuid}', [AntenneController::class, 'update'], ['auth', 'perm:admin.antennes.update']);

    $r->get('/admin/users', [UserController::class, 'index'], ['auth', 'perm:admin.users.view']);
    $r->get('/admin/users/new', [UserController::class, 'create'], ['auth', 'perm:admin.users.create']);
    $r->post('/admin/users', [UserController::class, 'store'], ['auth', 'perm:admin.users.create']);
    $r->get('/admin/users/{uuid}', [UserController::class, 'edit'], ['auth', 'perm:admin.users.update']);
    $r->post('/admin/users/{uuid}', [UserController::class, 'update'], ['auth', 'perm:admin.users.update']);
    $r->post('/admin/users/{uuid}/reset-password', [UserController::class, 'resetPassword'], ['auth', 'perm:admin.users.update']);
    $r->post('/admin/users/{uuid}/reset-mfa', [UserController::class, 'resetMfa'], ['auth', 'perm:admin.users.update']);

    $r->get('/admin/roles', [RoleController::class, 'index'], ['auth', 'perm:admin.roles.view']);
    $r->post('/admin/roles', [RoleController::class, 'store'], ['auth', 'perm:admin.roles.create']);
    $r->get('/admin/roles/{uuid}', [RoleController::class, 'show'], ['auth', 'perm:admin.roles.view']);
    $r->post('/admin/roles/{uuid}', [RoleController::class, 'update'], ['auth', 'perm:admin.roles.update']);

    $r->get('/admin/ref/{entity}', [ReferenceController::class, 'index'], ['auth', 'perm:admin.reference.view']);
    $r->get('/admin/ref/{entity}/new', [ReferenceController::class, 'create'], ['auth', 'perm:admin.reference.create']);
    $r->post('/admin/ref/{entity}', [ReferenceController::class, 'store'], ['auth', 'perm:admin.reference.create']);
    $r->get('/admin/ref/{entity}/{uuid}', [ReferenceController::class, 'edit'], ['auth', 'perm:admin.reference.update']);
    $r->post('/admin/ref/{entity}/{uuid}', [ReferenceController::class, 'update'], ['auth', 'perm:admin.reference.update']);

    $r->get('/admin/audit', [AuditController::class, 'index'], ['auth', 'perm:audit.logs.view']);
};
