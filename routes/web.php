<?php
declare(strict_types=1);

use App\Controllers\Admin\AntenneController;
use App\Controllers\Admin\AuditController;
use App\Controllers\Admin\ReferenceController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\UserController;
use App\Controllers\AuthController;
use App\Controllers\Care\AttendanceController;
use App\Controllers\Care\CareController;
use App\Controllers\Care\PpaController;
use App\Controllers\Care\RecordController;
use App\Controllers\Care\SessionController;
use App\Controllers\Care\TemplateController;
use App\Controllers\Children\ChildController;
use App\Controllers\Children\DocumentController;
use App\Controllers\Children\GuardianController;
use App\Controllers\Children\TransferController;
use App\Controllers\DashboardController;
use App\Controllers\School\GradeController;
use App\Controllers\School\GroupController;
use App\Controllers\Planning\AppointmentController;
use App\Controllers\Planning\LeaveController;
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

    // Accompagnement (Phase 3) — l'accès réel est décidé par ClinicalAccess (périmètre + équipe / supervision / bris de glace)
    $r->get('/care/children', [CareController::class, 'index'], ['auth', 'perm:clinical.view|clinical.supervise']);
    $r->get('/care/breakglass', [CareController::class, 'breakGlassIndex'], ['auth', 'perm:clinical.breakglass.review']);
    $r->post('/care/breakglass/{item}/review', [CareController::class, 'breakGlassReview'], ['auth', 'perm:clinical.breakglass.review']);
    $r->get('/care/due', [CareController::class, 'due'], ['auth', 'perm:clinical.view|clinical.supervise']);
    $r->get('/care/children/{uuid}/timeline', [CareController::class, 'timeline'], ['auth', 'perm:clinical.view|clinical.supervise|clinical.breakglass']);
    $r->get('/care/children/{uuid}', [CareController::class, 'show'], ['auth', 'perm:clinical.view|clinical.supervise|clinical.breakglass']);
    $r->post('/care/children/{uuid}/team', [CareController::class, 'addMember'], ['auth', 'perm:careteam.manage']);
    $r->post('/care/children/{uuid}/team/{item}/end', [CareController::class, 'endMember'], ['auth', 'perm:careteam.manage']);
    $r->post('/care/children/{uuid}/breakglass', [CareController::class, 'breakGlass'], ['auth', 'perm:clinical.breakglass']);
    $r->get('/care/children/{uuid}/records/new', [RecordController::class, 'create'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records', [RecordController::class, 'store'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/medical', [RecordController::class, 'medical'], ['auth', 'perm:clinical.medical.view']);
    $r->get('/care/children/{uuid}/records/{item}', [RecordController::class, 'show'], ['auth', 'perm:clinical.view|clinical.supervise']);
    $r->get('/care/children/{uuid}/records/{item}/edit', [RecordController::class, 'edit'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records/{item}', [RecordController::class, 'update'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records/{item}/validate', [RecordController::class, 'validateRecord'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records/{item}/delete', [RecordController::class, 'delete'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records/{item}/addendum', [RecordController::class, 'addendum'], ['auth', 'perm:clinical.create|clinical.medical.write']);
    $r->post('/care/children/{uuid}/records/{item}/share', [RecordController::class, 'share'], ['auth', 'perm:clinical.share']);
    $r->get('/care/children/{uuid}/ppa', [PpaController::class, 'index'], ['auth', 'perm:clinical.view|clinical.supervise']);
    $r->post('/care/children/{uuid}/ppa', [PpaController::class, 'create'], ['auth', 'perm:ppa.create']);
    $r->post('/care/children/{uuid}/ppa/{item}/objectives', [PpaController::class, 'addObjective'], ['auth', 'perm:ppa.create']);
    $r->post('/care/children/{uuid}/ppa/{item}/objectives/{obj}/status', [PpaController::class, 'objectiveStatus'], ['auth', 'perm:ppa.create']);
    $r->post('/care/children/{uuid}/ppa/{item}/activate', [PpaController::class, 'activate'], ['auth', 'perm:ppa.validate']);
    $r->get('/care/templates', [TemplateController::class, 'index'], ['auth', 'perm:assessment.templates.manage']);
    $r->get('/care/templates/new', [TemplateController::class, 'create'], ['auth', 'perm:assessment.templates.manage']);
    $r->post('/care/templates', [TemplateController::class, 'store'], ['auth', 'perm:assessment.templates.manage']);
    $r->get('/care/templates/{uuid}/edit', [TemplateController::class, 'edit'], ['auth', 'perm:assessment.templates.manage']);
    $r->post('/care/templates/{uuid}', [TemplateController::class, 'update'], ['auth', 'perm:assessment.templates.manage']);
    $r->post('/care/templates/{uuid}/retire', [TemplateController::class, 'retire'], ['auth', 'perm:assessment.templates.manage']);
    $r->get('/care/sessions', [SessionController::class, 'index'], ['auth', 'perm:sessions.view|sessions.schedule|sessions.manage']);
    $r->get('/care/sessions/new', [SessionController::class, 'create'], ['auth', 'perm:sessions.schedule|sessions.manage']);
    $r->post('/care/sessions', [SessionController::class, 'store'], ['auth', 'perm:sessions.schedule|sessions.manage']);
    $r->get('/care/sessions/{uuid}', [SessionController::class, 'show'], ['auth', 'perm:sessions.view|sessions.schedule|sessions.manage']);
    $r->post('/care/sessions/{uuid}/cancel', [SessionController::class, 'cancel'], ['auth', 'perm:sessions.schedule|sessions.manage']);
    $r->post('/care/sessions/{uuid}/complete', [SessionController::class, 'complete'], ['auth', 'perm:sessions.schedule|sessions.manage']);
    $r->post('/care/sessions/{uuid}/replace', [SessionController::class, 'replace'], ['auth', 'perm:leaves.manage|sessions.manage']);
    $r->get('/planning/appointments', [AppointmentController::class, 'index'], ['auth', 'perm:appointments.view|appointments.manage']);
    $r->get('/planning/appointments/new', [AppointmentController::class, 'create'], ['auth', 'perm:appointments.manage']);
    $r->post('/planning/appointments', [AppointmentController::class, 'store'], ['auth', 'perm:appointments.manage']);
    $r->get('/planning/appointments/{uuid}', [AppointmentController::class, 'show'], ['auth', 'perm:appointments.view|appointments.manage']);
    $r->post('/planning/appointments/{uuid}/cancel', [AppointmentController::class, 'cancel'], ['auth', 'perm:appointments.view|appointments.manage']);
    $r->get('/planning/leaves', [LeaveController::class, 'index'], ['auth', 'perm:leaves.request|leaves.manage']);
    $r->post('/planning/leaves', [LeaveController::class, 'store'], ['auth', 'perm:leaves.request']);
    $r->get('/planning/leaves/{uuid}', [LeaveController::class, 'show'], ['auth', 'perm:leaves.request|leaves.manage']);
    $r->post('/planning/leaves/{uuid}/approve', [LeaveController::class, 'approve'], ['auth', 'perm:leaves.manage']);
    $r->post('/planning/leaves/{uuid}/refuse', [LeaveController::class, 'refuse'], ['auth', 'perm:leaves.manage']);
    $r->post('/planning/leaves/{uuid}/cancel', [LeaveController::class, 'cancel'], ['auth', 'perm:leaves.request']);
    $r->get('/school/groups', [GroupController::class, 'index'], ['auth', 'perm:timetable.view|timetable.manage']);
    $r->get('/school/groups/{uuid}', [GroupController::class, 'show'], ['auth', 'perm:timetable.view|timetable.manage']);
    $r->post('/school/groups/{uuid}/slots', [GroupController::class, 'addSlot'], ['auth', 'perm:timetable.manage']);
    $r->post('/school/groups/{uuid}/staff', [GroupController::class, 'assign'], ['auth', 'perm:timetable.manage']);
    $r->post('/school/groups/{uuid}/staff/{item}/remove', [GroupController::class, 'unassign'], ['auth', 'perm:timetable.manage']);
    $r->post('/school/slots/{uuid}/delete', [GroupController::class, 'deleteSlot'], ['auth', 'perm:timetable.manage']);
    $r->get('/school/grades', [GradeController::class, 'index'], ['auth', 'perm:school.view|school.read_all|school.grade|school.grade_all']);
    $r->post('/school/grades', [GradeController::class, 'save'], ['auth', 'perm:school.grade|school.grade_all']);
    $r->get('/school/groups/{uuid}/reports', [GradeController::class, 'reports'], ['auth', 'perm:school.view|school.read_all|school.grade|school.grade_all']);
    $r->get('/school/groups/{uuid}/reports/{item}', [GradeController::class, 'report'], ['auth', 'perm:school.view|school.read_all|school.grade|school.grade_all']);
    $r->post('/school/groups/{uuid}/reports/{item}', [GradeController::class, 'saveReport'], ['auth', 'perm:school.grade|school.grade_all']);
    $r->post('/school/groups/{uuid}/reports/{item}/validate', [GradeController::class, 'validateReport'], ['auth', 'perm:school.report.validate']);
    $r->post('/school/groups/{uuid}/reports/{item}/publish', [GradeController::class, 'publishReport'], ['auth', 'perm:school.report.publish']);
    $r->get('/school/attendance', [AttendanceController::class, 'index'], ['auth', 'perm:attendance.view|attendance.take']);
    $r->post('/school/attendance', [AttendanceController::class, 'save'], ['auth', 'perm:attendance.take']);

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
