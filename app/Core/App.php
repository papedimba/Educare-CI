<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\Admin;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Exceptions\HttpException;
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeaders;
use App\Repositories\AntenneRepository;
use App\Repositories\ChildRepository;
use App\Services\ChildService;
use App\Services\DocumentService;
use App\Services\GuardianService;
use App\Services\SequenceService;
use App\Services\TransferService;
use App\Services\UploadVerifier;
use App\Services\ClinicalAccess;
use App\Services\CareTeamService;
use App\Services\ClinicalService;
use App\Services\PpaService;
use App\Services\TherapyService;
use App\Services\PlanningGuard;
use App\Services\AccountingService;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Services\ExpenseService;
use App\Services\Leisure\LeisurePortalService;
use App\Services\Leisure\LeisureService;
use App\Services\WhatsApp\CloudApiTransport;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppTransport;
use App\Services\Site\PublicRequestService;
use App\Services\Site\SiteCmsService;
use App\Services\Site\SiteStarterService;
use App\Services\Site\SiteMediaService;
use App\Services\Site\SiteService;
use App\Services\Coaching\CoachingPortalService;
use App\Services\Coaching\CoachingService;
use App\Services\Coaching\CoachingWorkshopService;
use App\Services\Intervention\InterventionPortalService;
use App\Services\Intervention\InterventionReportService;
use App\Services\Intervention\InterventionService;
use App\Services\Support\SupportPortalService;
use App\Services\Support\SupportService;
use App\Services\Aesh\AeshAssessmentService;
use App\Services\Aesh\AeshService;
use App\Services\Aesh\AeshTeachingService;
use App\Services\Boarding\BoardingActivityService;
use App\Services\Boarding\BoardingBillingService;
use App\Services\Boarding\BoardingPortalService;
use App\Services\Boarding\BoardingReportService;
use App\Services\Boarding\BoardingStaffService;
use App\Services\Boarding\BoardingService;
use App\Services\DirectionDashboardService;
use App\Services\PayrollService;
use App\Services\Portal\FollowupReplyService;
use App\Services\Portal\InvitationService;
use App\Services\Portal\MessagingService;
use App\Services\Portal\NotificationService;
use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalRequestService;
use App\Services\Portal\PortalService;
use App\Services\SubscriptionService;
use App\Services\TreasuryService;
use App\Services\FinanceReportService;
use App\Services\Payment\PaymentProvider;
use App\Services\Payment\ManualProvider;
use App\Services\FollowUpService;
use App\Services\TimetableService;
use App\Services\SchoolService;
use App\Services\AssessmentTemplateService;
use App\Services\LeaveService;
use App\Services\AppointmentService;
use App\Services\AttendanceService;
use App\Services\ParentMeetingService;
use App\Services\BreakGlassService;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AccessControl;
use App\Services\AntenneService;
use App\Services\AuditLogger;
use App\Services\Auth\AuthService;
use App\Services\Auth\PasswordHasher;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\RateLimiter;
use App\Services\LogMailer;
use App\Services\Mailer;
use App\Services\ReferenceService;
use App\Services\RoleService;
use App\Services\UserService;
use Throwable;

final class App
{
    public readonly Container $c;
    public readonly Router $router;

    public function __construct(public readonly string $root, ?Container $container = null)
    {
        $this->c = $container ?? new Container();
        $this->registerServices();
        $this->router = new Router();
        (require $root . '/routes/web.php')($this->router);
    }

    private function registerServices(): void
    {
        $c = $this->c;
        $root = $this->root;
        $def = static function (string $id, callable $f) use ($c): void {
            // Les surcharges (tests) enregistrées avant le constructeur restent prioritaires.
            try {
                $c->get($id);
            } catch (\RuntimeException) {
                $c->set($id, $f);
            }
        };
        $def(Database::class, static fn () => Database::connect(
            Env::get('DB_HOST', '127.0.0.1'), (int) Env::get('DB_PORT', '3306'),
            (string) Env::get('DB_NAME'), (string) Env::get('DB_USER'), (string) Env::get('DB_PASS', '')
        ));
        $def(Logger::class, static fn () => new Logger($root . '/storage/logs'));
        $def(Crypto::class, static fn () => Crypto::fromEnv());
        $def(Session::class, static fn () => new Session());
        $def(Csrf::class, static fn ($c) => new Csrf($c->get(Session::class)));
        $def(View::class, static fn ($c) => new View($root . '/resources/views', $c->get(Session::class), $c->get(Csrf::class)));
        $def(PasswordHasher::class, static fn () => new PasswordHasher());
        $def(PasswordPolicy::class, static fn () => new PasswordPolicy());
        $def(RateLimiter::class, static fn ($c) => new RateLimiter($c->get(Database::class)));
        $def(UserRepository::class, static fn ($c) => new UserRepository($c->get(Database::class)));
        $def(AntenneRepository::class, static fn ($c) => new AntenneRepository($c->get(Database::class)));
        $def(RoleRepository::class, static fn ($c) => new RoleRepository($c->get(Database::class)));
        $def(AccessControl::class, static fn ($c) => new AccessControl($c->get(Database::class)));
        $def(AuditLogger::class, static fn ($c) => new AuditLogger($c->get(Database::class)));
        $def(Mailer::class, static fn () => (string) Env::get('MAIL_HOST', '') !== ''
            ? new \App\Services\SmtpMailer((string) Env::get('MAIL_HOST'), (int) Env::get('MAIL_PORT', '465'), (string) Env::get('MAIL_ENCRYPTION', 'ssl'), (string) Env::get('MAIL_USER', ''), (string) Env::get('MAIL_PASS', ''), (string) Env::get('MAIL_FROM', ''), (string) Env::get('MAIL_FROM_NAME', 'CESPSY'))
            : new LogMailer($root . '/storage/logs/mail-dev.log', Env::get('APP_ENV') === 'production'));
        $def(AuthService::class, static fn ($c) => new AuthService(
            $c->get(Database::class), $c->get(UserRepository::class), $c->get(PasswordHasher::class), $c->get(PasswordPolicy::class),
            $c->get(RateLimiter::class), $c->get(AccessControl::class), $c->get(Crypto::class), $c->get(AuditLogger::class)
        ));
        $def(PasswordResetService::class, static fn ($c) => new PasswordResetService(
            $c->get(Database::class), $c->get(UserRepository::class), $c->get(PasswordHasher::class), $c->get(PasswordPolicy::class),
            $c->get(Mailer::class), $c->get(AuditLogger::class), (string) Env::get('APP_URL', 'http://localhost:8000')
        ));
        $def(UserService::class, static fn ($c) => new UserService(
            $c->get(Database::class), $c->get(UserRepository::class), $c->get(RoleRepository::class), $c->get(AntenneRepository::class),
            $c->get(AccessControl::class), $c->get(PasswordHasher::class), $c->get(AuditLogger::class)
        ));
        $def(RoleService::class, static fn ($c) => new RoleService($c->get(Database::class), $c->get(RoleRepository::class), $c->get(AuditLogger::class)));
        $def(AntenneService::class, static fn ($c) => new AntenneService($c->get(Database::class), $c->get(AntenneRepository::class), $c->get(AuditLogger::class)));
        $def(ReferenceService::class, static fn ($c) => new ReferenceService($c->get(Database::class), $c->get(AuditLogger::class)));
        $def(ChildRepository::class, static fn ($c) => new ChildRepository($c->get(Database::class)));
        $def(SequenceService::class, static fn ($c) => new SequenceService($c->get(Database::class)));
        $def(UploadVerifier::class, static fn () => new UploadVerifier());
        $def(ChildService::class, static fn ($c) => new ChildService(
            $c->get(Database::class), $c->get(ChildRepository::class), $c->get(AntenneRepository::class), $c->get(SequenceService::class), $c->get(AuditLogger::class)
        ));
        $def(GuardianService::class, static fn ($c) => new GuardianService($c->get(Database::class), $c->get(ChildRepository::class), $c->get(Crypto::class), $c->get(AuditLogger::class)));
        $def(DocumentService::class, static fn ($c) => new DocumentService(
            $c->get(Database::class), $c->get(ChildRepository::class), $c->get(Crypto::class), $c->get(AuditLogger::class), $c->get(UploadVerifier::class),
            Env::get('DOCUMENTS_DIR') ?: $root . '/storage/documents', (int) Env::get('DOCUMENT_MAX_BYTES', '5242880')
        ));
        $def(TransferService::class, static fn ($c) => new TransferService($c->get(Database::class), $c->get(ChildRepository::class), $c->get(AntenneRepository::class), $c->get(AuditLogger::class)));
        $def(ClinicalAccess::class, static fn ($c) => new ClinicalAccess($c->get(Database::class), $c->get(ChildRepository::class)));
        $def(CareTeamService::class, static fn ($c) => new CareTeamService($c->get(Database::class), $c->get(ChildRepository::class), $c->get(AccessControl::class), $c->get(AuditLogger::class)));
        $def(ClinicalService::class, static fn ($c) => new ClinicalService($c->get(Database::class), $c->get(Crypto::class), $c->get(ClinicalAccess::class), $c->get(AuditLogger::class), $c->get(AssessmentTemplateService::class)));
        $def(PpaService::class, static fn ($c) => new PpaService($c->get(Database::class), $c->get(Crypto::class), $c->get(ClinicalAccess::class), $c->get(AuditLogger::class)));
        $def(TherapyService::class, static fn ($c) => new TherapyService($c->get(Database::class), $c->get(AccessControl::class), $c->get(ClinicalAccess::class), $c->get(AuditLogger::class), $c->get(PlanningGuard::class)));
        $def(PlanningGuard::class, static fn ($c) => new PlanningGuard($c->get(Database::class)));
        $def(AssessmentTemplateService::class, static fn ($c) => new AssessmentTemplateService($c->get(Database::class), $c->get(AuditLogger::class)));
        $def(TimetableService::class, static fn ($c) => new TimetableService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class)));
        $def(SchoolService::class, static fn ($c) => new SchoolService($c->get(Database::class), $c->get(Crypto::class), $c->get(AuditLogger::class)));
        $def(FollowUpService::class, static fn ($c) => new FollowUpService($c->get(Database::class), $c->get(ClinicalAccess::class), $c->get(ClinicalService::class), $c->get(PpaService::class), $c->get(CareTeamService::class)));
        $def(PaymentProvider::class, static fn () => new ManualProvider());
        $def(AccountingService::class, static fn ($c) => new AccountingService($c->get(Database::class), $c->get(SequenceService::class), $c->get(AuditLogger::class)));
        $def(BillingService::class, static fn ($c) => new BillingService($c->get(Database::class), $c->get(SequenceService::class), $c->get(AccountingService::class), $c->get(AuditLogger::class)));
        $def(PaymentService::class, static fn ($c) => new PaymentService($c->get(Database::class), $c->get(SequenceService::class), $c->get(AccountingService::class), $c->get(AuditLogger::class), $c->get(PaymentProvider::class)));
        $def(ExpenseService::class, static fn ($c) => new ExpenseService($c->get(Database::class), $c->get(SequenceService::class), $c->get(AccountingService::class), $c->get(AuditLogger::class)));
        $def(TreasuryService::class, static fn ($c) => new TreasuryService($c->get(Database::class), $c->get(AccountingService::class), $c->get(AuditLogger::class)));
        $def(FinanceReportService::class, static fn ($c) => new FinanceReportService($c->get(Database::class)));
        $def(PayrollService::class, static fn ($c) => new PayrollService($c->get(Database::class), $c->get(UserRepository::class), $c->get(AccountingService::class), $c->get(AuditLogger::class)));
        $def(SubscriptionService::class, static fn ($c) => new SubscriptionService($c->get(Database::class), $c->get(BillingService::class), $c->get(AuditLogger::class)));
        $def(BoardingService::class, static fn ($c) => new BoardingService($c->get(Database::class), $c->get(Crypto::class), $c->get(ChildRepository::class), $c->get(AuditLogger::class), $c->get(ClinicalAccess::class), $c->get(NotificationService::class)));
        $def(SupportService::class, static fn ($c) => new SupportService($c->get(Database::class), $c->get(Crypto::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(LeisureService::class, static fn ($c) => new LeisureService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(NotificationService::class), $c->get(BillingService::class)));
        $def(LeisurePortalService::class, static fn ($c) => new LeisurePortalService($c->get(Database::class), $c->get(LeisureService::class)));
        $def(InterventionService::class, static fn ($c) => new InterventionService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(InterventionReportService::class, static fn ($c) => new InterventionReportService($c->get(Database::class), $c->get(Crypto::class), $c->get(InterventionService::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(SiteStarterService::class, static fn ($c) => new SiteStarterService($c->get(Database::class), $c->get(AuditLogger::class), $c->get(SiteService::class), $c->get(SiteCmsService::class)));
        $def(SiteCmsService::class, static fn ($c) => new SiteCmsService($c->get(Database::class), $c->get(AuditLogger::class)));
        $def(SiteMediaService::class, static fn ($c) => new SiteMediaService(
            $c->get(Database::class), $c->get(AuditLogger::class), $c->get(UploadVerifier::class),
            Env::get('SITE_MEDIA_DIR') ?: rtrim(Env::get('DOCUMENTS_DIR') ?: $root . '/storage/documents', '/') . '/site_media', (int) Env::get('SITE_MEDIA_MAX_BYTES', '5242880')
        ));
        $def(SiteService::class, static fn ($c) => new SiteService($c->get(Database::class), $c->get(AuditLogger::class)));
        $def(PublicRequestService::class, static fn ($c) => new PublicRequestService($c->get(Database::class), $c->get(Crypto::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(CoachingService::class, static fn ($c) => new CoachingService($c->get(Database::class), $c->get(Crypto::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(CoachingWorkshopService::class, static fn ($c) => new CoachingWorkshopService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(NotificationService::class), $c->get(BillingService::class)));
        $def(CoachingPortalService::class, static fn ($c) => new CoachingPortalService($c->get(Database::class), $c->get(Crypto::class), $c->get(CoachingWorkshopService::class)));
        $def(InterventionPortalService::class, static fn ($c) => new InterventionPortalService($c->get(Database::class), $c->get(Crypto::class)));
        $def(SupportPortalService::class, static fn ($c) => new SupportPortalService($c->get(Database::class), $c->get(Crypto::class)));
        $def(AeshService::class, static fn ($c) => new AeshService($c->get(Database::class), $c->get(Crypto::class), $c->get(AuditLogger::class), $c->get(BillingService::class)));
        $def(AeshTeachingService::class, static fn ($c) => new AeshTeachingService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class), $c->get(AeshService::class)));
        $def(AeshAssessmentService::class, static fn ($c) => new AeshAssessmentService($c->get(Database::class), $c->get(AuditLogger::class), $c->get(AeshService::class), $c->get(SequenceService::class)));
        $def(BoardingReportService::class, static fn ($c) => new BoardingReportService($c->get(Database::class), $c->get(Crypto::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(BoardingStaffService::class, static fn ($c) => new BoardingStaffService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class)));
        $def(BoardingActivityService::class, static fn ($c) => new BoardingActivityService($c->get(Database::class), $c->get(AccessControl::class), $c->get(AuditLogger::class)));
        $def(BoardingBillingService::class, static fn ($c) => new BoardingBillingService($c->get(Database::class), $c->get(BillingService::class), $c->get(AuditLogger::class)));
        $def(BoardingPortalService::class, static fn ($c) => new BoardingPortalService($c->get(Database::class), $c->get(Crypto::class)));
        $def(DirectionDashboardService::class, static fn ($c) => new DirectionDashboardService($c->get(Database::class)));
        $def(PortalAccess::class, static fn ($c) => new PortalAccess($c->get(Database::class)));
        $def(NotificationService::class, static fn ($c) => new NotificationService($c->get(Database::class), $c->get(Mailer::class), (string) Env::get('APP_URL', 'http://localhost:8000'), $c->get(WhatsAppService::class)));
        $def(WhatsAppTransport::class, static fn () => new CloudApiTransport((string) Env::get('WHATSAPP_PHONE_NUMBER_ID', ''), (string) Env::get('WHATSAPP_ACCESS_TOKEN', ''), (string) Env::get('WHATSAPP_API_VERSION', 'v21.0')));
        $def(WhatsAppService::class, static fn ($c) => new WhatsAppService($c->get(Database::class), $c->get(Crypto::class), $c->get(WhatsAppTransport::class), $c->get(AuditLogger::class)));
        $def(PortalService::class, static fn ($c) => new PortalService($c->get(Database::class), $c->get(Crypto::class), $c->get(DocumentService::class)));
        $def(InvitationService::class, static fn ($c) => new InvitationService(
            $c->get(Database::class), $c->get(ChildRepository::class), $c->get(UserRepository::class), $c->get(PasswordHasher::class), $c->get(PasswordPolicy::class),
            $c->get(Mailer::class), $c->get(AuditLogger::class), (string) Env::get('APP_URL', 'http://localhost:8000')
        ));
        $def(MessagingService::class, static fn ($c) => new MessagingService($c->get(Database::class), $c->get(Crypto::class), $c->get(PortalAccess::class), $c->get(NotificationService::class), $c->get(AuditLogger::class)));
        $def(FollowupReplyService::class, static fn ($c) => new FollowupReplyService($c->get(Database::class), $c->get(Crypto::class), $c->get(NotificationService::class), $c->get(AuditLogger::class)));
        $def(PortalRequestService::class, static fn ($c) => new PortalRequestService($c->get(Database::class), $c->get(Crypto::class), $c->get(NotificationService::class), $c->get(AuditLogger::class)));
        $def(LeaveService::class, static fn ($c) => new LeaveService($c->get(Database::class), $c->get(UserRepository::class), $c->get(AuditLogger::class)));
        $def(AppointmentService::class, static fn ($c) => new AppointmentService($c->get(Database::class), $c->get(Crypto::class), $c->get(AccessControl::class), $c->get(PlanningGuard::class), $c->get(AuditLogger::class)));
        $def(ParentMeetingService::class, static fn ($c) => new ParentMeetingService($c->get(Database::class), $c->get(AuditLogger::class), $c->get(NotificationService::class)));
        $def(AttendanceService::class, static fn ($c) => new AttendanceService($c->get(Database::class), $c->get(AuditLogger::class)));
        $def(BreakGlassService::class, static fn ($c) => new BreakGlassService($c->get(Database::class), $c->get(ChildRepository::class), $c->get(ClinicalAccess::class), $c->get(AuditLogger::class)));
        $def(AuthMiddleware::class, static fn ($c) => new AuthMiddleware($c->get(Session::class), $c->get(UserRepository::class), $c->get(AccessControl::class)));
        $def(SecurityHeaders::class, static fn () => new SecurityHeaders(Env::get('APP_ENV') === 'production'));
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (HttpException $e) {
            $response = $this->errorResponse($request, $e->status, $e->getMessage());
        } catch (Throwable $e) {
            $this->c->get(Logger::class)->error('Exception non gérée', ['class' => $e::class, 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
            $debug = Env::bool('APP_DEBUG') && Env::get('APP_ENV') !== 'production';
            $response = $this->errorResponse($request, 500, $debug ? $e->getMessage() : "Une erreur est survenue. Réessayez ou contactez l'administrateur.");
        }
        return $this->c->get(SecurityHeaders::class)->apply($request, $response);
    }

    private function dispatch(Request $request): Response
    {
        $m = $this->router->match($request->method === 'HEAD' ? 'GET' : $request->method, $request->path);
        if ($m === null) {
            throw HttpException::notFound();
        }
        $request->params = $m['params'];

        // CSRF sur toute requête modifiante
        // Les webhooks de prestataires n'ont pas de session : ils sont authentifiés par signature (vérifiée par leur contrôleur).
        if (!in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true) && !str_starts_with($request->path, '/webhooks/')) {
            $given = $request->post['_token'] ?? $request->header('X-CSRF-Token');
            if (!$this->c->get(Csrf::class)->verify(is_string($given) ? $given : null)) {
                throw new HttpException(419, 'Formulaire expiré ou invalide. Rechargez la page et réessayez.');
            }
        }

        $view = $this->c->get(View::class);
        $view->currentPath = $request->path;

        foreach ($m['middleware'] as $mw) {
            if ($mw === 'auth') {
                $r = $this->c->get(AuthMiddleware::class)->handle($request);
                if ($r !== null) {
                    return $r;
                }
                $view->actor = $request->attr('actor');
                $view->user = $request->attr('user');
                $view->unread = $this->c->get(NotificationService::class)->unreadCount((int) $request->attr('user')['id']);
                $view->recent = $this->c->get(NotificationService::class)->inbox((int) $request->attr('user')['id'], 6);
                if (($request->attr('user')['user_type'] ?? '') === 'GUARDIAN') {
                    $view->portalChildren = $this->c->get(PortalAccess::class)->children((int) $request->attr('user')['id']);
                }
            } elseif ($mw === 'portal') { // espace parent : comptes GUARDIAN rattachés à un responsable légal uniquement
                $u = $request->attr('user');
                if ($u === null || $u['user_type'] !== 'GUARDIAN' || $this->c->get(PortalAccess::class)->guardianOf((int) $u['id']) === null) {
                    throw HttpException::forbidden();
                }
            } elseif (str_starts_with($mw, 'perm:')) {
                $actor = $request->attr('actor');
                $ok = false;
                foreach (explode('|', substr($mw, 5)) as $perm) { // « perm:a|b » = l'une ou l'autre
                    $ok = $ok || ($actor !== null && $actor->can($perm));
                }
                if (!$ok) {
                    throw HttpException::forbidden();
                }
            }
        }

        [$class, $method] = $m['handler'];
        $controller = new $class($this->c);
        return $controller->$method($request);
    }

    private function errorResponse(Request $request, int $status, string $message): Response
    {
        $titles = [403 => 'Accès refusé', 404 => 'Page introuvable', 419 => 'Session expirée', 500 => 'Erreur'];
        $view = $this->c->get(View::class);
        $view->currentPath = $request->path;
        $html = $view->render('error', ['status' => $status, 'heading' => $titles[$status] ?? 'Erreur', 'message' => $message]);
        return Response::html($html, $status);
    }
}
