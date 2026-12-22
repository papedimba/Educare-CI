<?php
declare(strict_types=1);

namespace App\Controllers\Portal;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\ParentMeetingService;
use App\Services\Portal\FollowupReplyService;
use App\Services\Portal\MessagingService;
use App\Services\Portal\NotificationService;
use App\Services\Portal\PortalAccess;
use App\Services\Portal\PortalRequestService;
use App\Services\Portal\PortalService;

/** Espace parent. Chaque action passe par PortalAccess::link() (lien actif + droit) avant toute lecture. */
final class PortalController extends BaseController
{
    private function uid(Request $r): int
    {
        return (int) $this->user($r)['id'];
    }

    private function link(Request $r, ?string $perm = null): array
    {
        return $this->c->get(PortalAccess::class)->link($this->uid($r), $r->params['uuid'], $perm);
    }

    private function page(string $tpl, string $title, array $link, array $data = [], int $status = 200): Response
    {
        return $this->view('portal/' . $tpl, $data + ['title' => $title, 'link' => $link], $status, 'layout_portal');
    }

    public function home(Request $r): Response
    {
        $access = $this->c->get(PortalAccess::class);
        $children = $access->children($this->uid($r));
        if ($children === []) {
            $n = $this->c->get(NotificationService::class);
            return $this->view('portal/home', [
                'title' => 'Mon espace parent', 'children' => [],
                'notifications' => $n->inbox($this->uid($r), 10), 'unread' => $n->unreadCount($this->uid($r)), 'mfa' => (int) $this->user($r)['mfa_enabled'] === 1,
            ], 200, 'layout_portal');
        }
        $link = $access->link($this->uid($r), (string) $children[0]['uuid']);
        return $this->dashboard($link, $children, (int) $this->user($r)['mfa_enabled'] === 1);
    }

    /** Tableau de bord d'un enfant (accueil du portail et page enfant) : mêmes données, mêmes droits de lien. */
    private function dashboard(array $link, array $children, bool $mfa): Response
    {
        return $this->page('child', 'Tableau de bord', $link, [
            'summary' => $this->c->get(PortalService::class)->summary($link), 'children' => $children, 'hero' => true, 'mfa' => $mfa,
        ]);
    }

    public function readNotifications(Request $r): Response
    {
        $this->c->get(NotificationService::class)->markAllRead($this->uid($r));
        return $this->redirect('/portal');
    }

    public function child(Request $r): Response
    {
        $link = $this->link($r);
        return $this->dashboard($link, $this->c->get(PortalAccess::class)->children($this->uid($r)), (int) $this->user($r)['mfa_enabled'] === 1);
    }

    public function attendance(Request $r): Response
    {
        $link = $this->link($r, 'portal.attendance.view');
        return $this->page('attendance', 'Présences et absences', $link, ['rows' => $this->c->get(PortalService::class)->attendance($link)]);
    }

    public function appointments(Request $r): Response
    {
        $link = $this->link($r, 'portal.appointments.view');
        return $this->page('appointments', 'Rendez-vous', $link, [
            'rows' => $this->c->get(PortalService::class)->appointments($link), 'meetings' => $this->c->get(ParentMeetingService::class)->upcomingFor($link),
        ]);
    }

    public function respondMeeting(Request $r): Response
    {
        $link = $this->link($r, 'portal.appointments.view');
        try {
            $this->c->get(ParentMeetingService::class)->respond($link, $this->uid($r), $r->params['item'], $r->str('response'), $r);
            $this->flash('success', 'Votre réponse est enregistrée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/portal/children/' . $link['uuid'] . '/appointments');
    }

    public function followups(Request $r): Response
    {
        $link = $this->link($r, 'portal.followups.view');
        return $this->page('followups', 'Suivis partagés', $link, ['rows' => $this->c->get(PortalService::class)->followups($link, $this->uid($r), $r)]);
    }

    public function followup(Request $r, array $errors = [], int $code = 200): Response
    {
        $link = $this->link($r, 'portal.followups.view');
        $d = $this->c->get(FollowupReplyService::class)->detail($link, $r->params['item']);
        return $this->page('followup', $d['title'] !== '' ? $d['title'] : 'Suivi', $link, ['f' => $d, 'kinds' => FollowupReplyService::KINDS, 'errors' => $errors, 'input' => $r->post], $code);
    }

    public function confirmRead(Request $r): Response
    {
        $link = $this->link($r, 'portal.followups.view');
        $this->c->get(FollowupReplyService::class)->confirmRead($link, $this->uid($r), $r->params['item'], $r);
        $this->flash('success', 'Lecture confirmée : le professionnel le verra.');
        return $this->redirect('/portal/children/' . $link['uuid'] . '/followups/' . $r->params['item']);
    }

    public function replyFollowup(Request $r): Response
    {
        $link = $this->link($r, 'portal.followups.view');
        try {
            $this->c->get(FollowupReplyService::class)->reply($link, $this->uid($r), $r->params['item'], $r->post, $r);
            $this->flash('success', 'Votre message a été transmis au professionnel.');
            return $this->redirect('/portal/children/' . $link['uuid'] . '/followups/' . $r->params['item']);
        } catch (ValidationException $e) {
            return $this->followup($r, $e->errors, 422);
        }
    }

    public function boarding(Request $r): Response
    {
        $link = $this->link($r, 'portal.boarding.view');
        return $this->page('boarding', 'Internat', $link, $this->c->get(\App\Services\Boarding\BoardingPortalService::class)->view($link, $this->uid($r), $r) + ['kinds' => \App\Services\Boarding\BoardingService::KINDS, 'nightLabels' => \App\Services\Boarding\BoardingService::NIGHTS]);
    }

    public function coaching(Request $r): Response
    {
        $link = $this->link($r);
        if (empty($link['perms']['portal.coaching.view']) && empty($link['perms']['portal.coaching.register'])) {
            throw \App\Exceptions\HttpException::forbidden();
        }
        return $this->page('coaching', 'Coaching parental', $link, $this->c->get(\App\Services\Coaching\CoachingPortalService::class)->view($link, $this->uid($r), $r));
    }

    public function coachingRegister(Request $r): Response
    {
        return $this->coachingAct($r, fn (array $link) => $this->c->get(\App\Services\Coaching\CoachingWorkshopService::class)->registerFromPortal($link, $this->uid($r), $r->params['item'], $r), 'Vous êtes inscrit(e) à la formation.');
    }

    public function coachingCancel(Request $r): Response
    {
        return $this->coachingAct($r, fn (array $link) => $this->c->get(\App\Services\Coaching\CoachingWorkshopService::class)->cancelFromPortal($link, $this->uid($r), $r->params['item'], $r), 'Inscription annulée.');
    }

    private function coachingAct(Request $r, callable $fn, string $ok): Response
    {
        $link = $this->link($r, 'portal.coaching.register');
        try {
            $fn($link);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/portal/children/' . $link['uuid'] . '/coaching');
    }

    public function interventions(Request $r): Response
    {
        $link = $this->link($r, 'portal.intervention.view');
        return $this->page('interventions', 'Interventions scolaires', $link, $this->c->get(\App\Services\Intervention\InterventionPortalService::class)->view($link, $this->uid($r), $r));
    }

    public function leisure(Request $r): Response
    {
        $link = $this->link($r, 'portal.leisure.view');
        return $this->page('leisure', 'Loisirs', $link, $this->c->get(\App\Services\Leisure\LeisurePortalService::class)->view($link, $this->uid($r), $r) + ['kinds' => \App\Services\Leisure\LeisureService::KINDS]);
    }

    public function leisureRegister(Request $r): Response
    {
        return $this->leisureAct($r, fn (array $link) => $this->c->get(\App\Services\Leisure\LeisureService::class)->registerFromPortal($link, $this->uid($r), $r->params['item'], $r), 'Votre enfant est inscrit. Votre inscription vaut autorisation parentale.');
    }

    public function leisureCancel(Request $r): Response
    {
        return $this->leisureAct($r, fn (array $link) => $this->c->get(\App\Services\Leisure\LeisureService::class)->cancelFromPortal($link, $this->uid($r), $r->params['item'], $r), 'Inscription annulée.');
    }

    private function leisureAct(Request $r, callable $fn, string $ok): Response
    {
        $link = $this->link($r, 'portal.leisure.register');
        try {
            $fn($link);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/portal/children/' . $link['uuid'] . '/leisure');
    }

    public function support(Request $r): Response
    {
        $link = $this->link($r, 'portal.support.view');
        return $this->page('support', 'Soutien scolaire', $link, $this->c->get(\App\Services\Support\SupportPortalService::class)->view($link, $this->uid($r), $r) + ['attLabels' => \App\Services\Support\SupportService::ATTENDANCE, 'objLabels' => \App\Services\Support\SupportService::OBJECTIVES]);
    }

    public function reportCards(Request $r): Response
    {
        $link = $this->link($r, 'portal.documents.view');
        return $this->page('reportcards', 'Bulletins', $link, ['rows' => $this->c->get(PortalService::class)->reportCards($link, $this->uid($r), $r)]);
    }

    public function documents(Request $r): Response
    {
        $link = $this->link($r, 'portal.documents.view');
        return $this->page('documents', 'Documents partagés', $link, ['rows' => $this->c->get(PortalService::class)->documents($link)]);
    }

    /** Délivre un lien signé (5 min) après revérification du droit. */
    public function documentLink(Request $r): Response
    {
        $link = $this->link($r, 'portal.documents.view');
        $svc = $this->c->get(PortalService::class);
        $doc = $svc->sharedDocument($link, $r->params['item']);
        return $this->redirect($svc->signedDocumentPath($this->uid($r), (string) $doc['uuid']));
    }

    /** Livraison : signature valide, utilisateur lié, ET droit revérifié. */
    public function download(Request $r): Response
    {
        $svc = $this->c->get(PortalService::class);
        $docUuid = $r->params['item'];
        $exp = (int) ($r->query['e'] ?? 0);
        $sig = (string) ($r->query['s'] ?? '');
        if (!$svc->verifySignature($this->uid($r), $docUuid, $exp, $sig)) {
            throw \App\Exceptions\HttpException::forbidden();
        }
        $link = $svc->linkForDocument($this->c->get(PortalAccess::class), $this->uid($r), $docUuid);
        $doc = $svc->sharedDocument($link, $docUuid);
        $d = $svc->readDocument($link, $doc, $this->uid($r), $r);
        $name = (string) $d['meta']['original_name'];
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'document';
        return new Response(200, $d['bytes'], [
            'Content-Type' => $d['meta']['mime'], 'Content-Length' => (string) strlen($d['bytes']), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name),
        ]);
    }

    public function invoices(Request $r): Response
    {
        $link = $this->link($r, 'portal.invoices.view');
        $svc = $this->c->get(PortalService::class);
        return $this->page('invoices', 'Factures et reçus', $link, ['invoices' => $svc->invoices($link), 'receipts' => $svc->receipts($link)]);
    }

    // ---- demandes ----

    public function requests(Request $r): Response
    {
        $link = $this->link($r);
        return $this->page('requests', 'Mes demandes', $link, $this->requestData($link, [], []));
    }

    public function createRequest(Request $r): Response
    {
        $link = $this->link($r);
        try {
            $this->c->get(PortalRequestService::class)->create($link, $this->uid($r), $r->post, $r);
            $this->flash('success', 'Votre demande a été transmise à l\'établissement.');
            return $this->redirect('/portal/children/' . $link['uuid'] . '/requests');
        } catch (ValidationException $e) {
            return $this->page('requests', 'Mes demandes', $link, $this->requestData($link, $e->errors, $r->post), 422);
        }
    }

    private function requestData(array $link, array $errors, array $input): array
    {
        $kinds = [];
        foreach (PortalRequestService::KINDS as $k => $label) {
            if (!empty($link['perms'][PortalRequestService::permissionFor($k)])) {
                $kinds[$k] = $label;
            }
        }
        return ['rows' => $this->c->get(PortalRequestService::class)->listFor($link), 'kinds' => $kinds, 'errors' => $errors, 'input' => $input, 'statuses' => PortalRequestService::STATUSES];
    }

    // ---- messagerie ----

    public function messages(Request $r): Response
    {
        $link = $this->link($r, 'portal.messages.use');
        return $this->page('messages', 'Messagerie', $link, ['threads' => $this->c->get(MessagingService::class)->threadsFor($link), 'services' => MessagingService::SERVICES, 'errors' => [], 'input' => []]);
    }

    public function openThread(Request $r): Response
    {
        $link = $this->link($r, 'portal.messages.use');
        $svc = $this->c->get(MessagingService::class);
        try {
            $uuid = $svc->open($link, $this->uid($r), $r->post, $r);
            return $this->redirect('/portal/children/' . $link['uuid'] . '/messages/' . $uuid);
        } catch (ValidationException $e) {
            return $this->page('messages', 'Messagerie', $link, ['threads' => $svc->threadsFor($link), 'services' => MessagingService::SERVICES, 'errors' => $e->errors, 'input' => $r->post], 422);
        }
    }

    public function thread(Request $r): Response
    {
        $svc = $this->c->get(MessagingService::class);
        $t = $svc->threadForGuardian($this->uid($r), $r->params['item']);
        if ($t['child_uuid'] !== $r->params['uuid']) {
            throw \App\Exceptions\HttpException::notFound();
        }
        return $this->page('thread', $t['subject'], $t['link'], ['thread' => $t, 'messages' => $svc->messages($t, 'GUARDIAN'), 'services' => MessagingService::SERVICES, 'errors' => []]);
    }

    public function reply(Request $r): Response
    {
        $svc = $this->c->get(MessagingService::class);
        $t = $svc->threadForGuardian($this->uid($r), $r->params['item']);
        if ($t['child_uuid'] !== $r->params['uuid']) {
            throw \App\Exceptions\HttpException::notFound();
        }
        try {
            $svc->reply($t, $this->uid($r), (string) ($r->post['body'] ?? ''), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', (string) (array_values($e->errors)[0] ?? 'Message invalide.'));
        }
        return $this->redirect('/portal/children/' . $t['child_uuid'] . '/messages/' . $t['uuid']);
    }
}
