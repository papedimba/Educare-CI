<?php
declare(strict_types=1);

namespace App\Services\Payment;

/**
 * Prestataire de paiement (Mobile Money, agrégateur). Un paiement distant n'est CONFIRME qu'après un verdict CONFIRMED
 * obtenu par vérification serveur à serveur (API ou webhook signé) : jamais sur simple déclaration de l'utilisateur.
 */
interface PaymentProvider
{
    public const CONFIRMED = 'CONFIRMED';
    public const FAILED = 'FAILED';
    public const UNKNOWN = 'UNKNOWN';

    public function name(): string;

    /** @return string CONFIRMED | FAILED | UNKNOWN (UNKNOWN = non vérifiable : le paiement reste en attente) */
    public function verify(string $reference, int $amount): string;
}
