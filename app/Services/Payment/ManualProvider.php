<?php
declare(strict_types=1);

namespace App\Services\Payment;

/** Aucun prestataire branché (B4 non tranchée) : rien n'est jamais vérifiable, donc aucun paiement distant n'est confirmé. */
final class ManualProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'MANUEL';
    }

    public function verify(string $reference, int $amount): string
    {
        return self::UNKNOWN;
    }
}
