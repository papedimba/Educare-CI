<?php
declare(strict_types=1);

namespace App\Controllers\WhatsApp;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Portal\PortalAccess;
use App\Services\WhatsApp\WhatsAppService;

/** Choix du responsable : recevoir ou non les notifications par WhatsApp (au niveau du responsable, pas de l'enfant). */
final class WhatsAppPortalController extends BaseController
{
    private function guardian(Request $r): array
    {
        return $this->c->get(PortalAccess::class)->guardianOf((int) $this->user($r)['id']) ?? throw HttpException::forbidden();
    }

    private function go(Request $r, callable $fn, string $ok): Response
    {
        try {
            $fn($this->guardian($r));
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/portal/whatsapp');
    }

    public function show(Request $r): Response
    {
        $g = $this->guardian($r);
        return $this->view('portal/whatsapp', ['title' => 'Notifications WhatsApp', 'available' => WhatsAppService::enabled(), 'consent' => $this->c->get(WhatsAppService::class)->consentOf((int) $g['id'])], 200, 'layout_portal');
    }

    public function start(Request $r): Response
    {
        return $this->go($r, fn (array $g) => $this->c->get(WhatsAppService::class)->requestOptIn($g, (int) $this->user($r)['id'], $r->str('phone'), $r), 'Un code vous a été envoyé par WhatsApp.');
    }

    public function confirm(Request $r): Response
    {
        return $this->go($r, fn (array $g) => $this->c->get(WhatsAppService::class)->confirm($g, (int) $this->user($r)['id'], $r->str('code'), $r), 'WhatsApp est activé pour vos notifications.');
    }

    public function stop(Request $r): Response
    {
        return $this->go($r, fn (array $g) => $this->c->get(WhatsAppService::class)->stop($g, (int) $this->user($r)['id'], $r), 'WhatsApp est désactivé : vos notifications restent dans votre espace parent.');
    }
}
