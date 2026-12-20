<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

/** Envoi d'un message à gabarit (« template ») par le prestataire. Aucun message libre : seuls des gabarits génériques approuvés. */
interface WhatsAppTransport
{
    /**
     * @param string $toDigits numéro international, chiffres seuls (ex. 2250102030405)
     * @param list<string> $bodyParams variables du corps du gabarit
     * @return string identifiant du message chez le prestataire
     * @throws WhatsAppException
     */
    public function sendTemplate(string $toDigits, string $template, string $language, array $bodyParams = [], bool $otpButton = false): string;
}
