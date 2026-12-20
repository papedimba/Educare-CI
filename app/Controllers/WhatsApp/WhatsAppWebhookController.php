<?php
declare(strict_types=1);

namespace App\Controllers\WhatsApp;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Services\WhatsApp\WhatsAppService;

/** Webhook du prestataire : sans session ni CSRF, authentifié par secret (vérification d'abonnement) et par signature HMAC (événements). */
final class WhatsAppWebhookController extends BaseController
{
    public function verify(Request $r): Response
    {
        $c = WhatsAppService::verifyChallenge((string) ($r->query['hub_mode'] ?? $r->query['hub.mode'] ?? ''), (string) ($r->query['hub_verify_token'] ?? $r->query['hub.verify_token'] ?? ''), (string) ($r->query['hub_challenge'] ?? $r->query['hub.challenge'] ?? ''));
        if ($c === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $c, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function receive(Request $r): Response
    {
        if (!WhatsAppService::webhookConfigured()) {
            throw HttpException::notFound();
        }
        $this->c->get(WhatsAppService::class)->handleWebhook($r->body, (string) ($r->header('X-Hub-Signature-256') ?? ''));
        return new Response(200, 'ok', ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
