<?php
declare(strict_types=1);

use App\Controllers\Admin\AntenneController;
use App\Controllers\Admin\AuditController;
use App\Controllers\Admin\ReferenceController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\UserController;
use App\Controllers\AuthController;
use App\Controllers\Children\ChildController;
use App\Controllers\Children\DocumentController;
use App\Controllers\Children\GuardianController;
use App\Controllers\Children\TransferController;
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

    // Enfants (Phase 2) — les routes statiques précèdent {uuid}
    $r->get('/children', [ChildController::class, 'index'], ['auth', 'perm:children.view']);
    $r->get('/children/new', [ChildController::class, 'create'], ['auth', 'perm:children.create']);
    $r->post('/children', [ChildController::class, 'store'], ['auth', 'perm:children.create']);
    $r->get('/children/transfers', [TransferController::class, 'index'], ['auth', 'perm:children.view']);
    $r->post('/children/transfers/{item}/approve', [TransferController::class, 'approve'], ['auth', 'perm:children.transfer.approve']);
    $r->post('/children/transfers/{item}/reject', [TransferController::class, 'reject'], ['auth', 'perm:children.transfer.approve']);
    $r->post('/children/transfers/{item}/cancel', [TransferController::class, 'cancel'], ['auth', 'perm:children.transfer.request']);
    $r->get('/children/{uuid}', [ChildController::class, 'show'], ['auth', 'perm:children.view']);
    $r->get('/children/{uuid}/edit', [ChildController::class, 'edit'], ['auth', 'perm:children.update']);
    $r->post('/children/{uuid}', [ChildController::class, 'update'], ['auth', 'perm:children.update']);
    $r->post('/children/{uuid}/status', [ChildController::class, 'changeStatus'], ['auth', 'perm:children.admit']);
    $r->post('/children/{uuid}/enroll', [ChildController::class, 'enroll'], ['auth', 'perm:children.admit']);
    $r->get('/children/{uuid}/photo', [ChildController::class, 'photo'], ['auth', 'perm:children.documents.view']);
    $r->post('/children/{uuid}/transfer', [TransferController::class, 'request'], ['auth', 'perm:children.transfer.request']);
    $r->post('/children/{uuid}/guardians', [GuardianController::class, 'add'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/guardians/link', [GuardianController::class, 'linkExisting'], ['auth', 'perm:children.guardians.update']);
    $r->get('/children/{uuid}/guardians/{item}', [GuardianController::class, 'edit'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/guardians/{item}', [GuardianController::class, 'update'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/guardians/{item}/end', [GuardianController::class, 'end'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/contacts', [GuardianController::class, 'addContact'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/contacts/{item}/delete', [GuardianController::class, 'deleteContact'], ['auth', 'perm:children.guardians.update']);
    $r->post('/children/{uuid}/documents', [DocumentController::class, 'upload'], ['auth', 'perm:children.documents.create']);
    $r->get('/children/{uuid}/documents/{item}', [DocumentController::class, 'download'], ['auth', 'perm:children.documents.view']);
    $r->post('/children/{uuid}/documents/{item}/delete', [DocumentController::class, 'delete'], ['auth', 'perm:children.documents.delete']);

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
