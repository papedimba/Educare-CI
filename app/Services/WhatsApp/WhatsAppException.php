<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

/** Échec d'envoi. `permanent` = inutile de réessayer (numéro invalide, gabarit refusé, jeton rejeté). */
final class WhatsAppException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false)
    {
        parent::__construct($message);
    }
}
