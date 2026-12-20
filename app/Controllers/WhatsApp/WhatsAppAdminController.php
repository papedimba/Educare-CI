<?php
declare(strict_types=1);

namespace App\Controllers\WhatsApp;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Services\WhatsApp\WhatsAppService;

/** Supervision du canal WhatsApp : compteurs, échecs, consentements (numéros masqués, aucun contenu de message). */
final class WhatsAppAdminController extends BaseController
{
    public function index(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('whatsapp/index', ['title' => 'WhatsApp', 'o' => $this->c->get(WhatsAppService::class)->overview($a), 'labels' => WhatsAppService::STATUSES, 'configured' => WhatsAppService::enabled(), 'webhook' => WhatsAppService::webhookConfigured(), 'canManage' => $a->can('whatsapp.manage')]);
    }

    public function revoke(Request $r): Response
    {
        $this->c->get(WhatsAppService::class)->revokeByStaff($this->actor($r), $r->params['uuid'], $r);
        $this->flash('success', 'Consentement WhatsApp retiré.');
        return $this->redirect('/whatsapp');
    }
}
