<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppTransport;

/** Transport par défaut des tests : refuse tout envoi, pour qu'aucun test n'atteigne jamais le réseau. */
final class BlockedWhatsAppTransport implements WhatsAppTransport
{
    public function sendTemplate(string $toDigits, string $template, string $language, array $bodyParams = [], bool $otpButton = false): string
    {
        throw new WhatsAppException('Envoi réseau interdit en test.', true);
    }
}
