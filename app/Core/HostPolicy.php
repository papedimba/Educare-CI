<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Répartition par nom de domaine : un domaine pour le site public, un autre pour l'application.
 *
 * - PUBLIC_HOST (ex. cespsy.hasifa-ai.com) : l'accueil « / » affiche le site public ; seules les adresses /site… y sont servies,
 *   toute autre adresse (connexion, Espace Parents, administration) est renvoyée vers APP_HOST.
 * - APP_HOST (ex. gw.cespsy.hasifa-ai.com) : l'application ; les pages publiques /site… sont renvoyées vers PUBLIC_HOST.
 * - Autre nom de domaine, ou variables absentes : aucun changement (comportement habituel).
 * Les cookies de session sont propres à chaque nom de domaine : le site public n'ouvre jamais de session de l'application.
 */
final class HostPolicy
{
    /** @return array{action:'pass'}|array{action:'rewrite',path:string}|array{action:'redirect',host:string} */
    public static function decide(string $host, string $path, string $publicHost, string $appHost): array
    {
        $host = self::normalize($host);
        $publicHost = self::normalize($publicHost);
        $appHost = self::normalize($appHost);
        if ($publicHost === '' || $appHost === '' || $publicHost === $appHost) {
            return ['action' => 'pass'];
        }
        $isSite = $path === '/site' || str_starts_with($path, '/site/');
        if ($host === $publicHost) {
            if ($path === '/') {
                return ['action' => 'rewrite', 'path' => '/site'];
            }
            return $isSite ? ['action' => 'pass'] : ['action' => 'redirect', 'host' => $appHost];
        }
        if ($host === $appHost && $isSite) {
            return ['action' => 'redirect', 'host' => $publicHost];
        }
        return ['action' => 'pass'];
    }

    /** Nom de domaine en minuscules, sans port ni point final. */
    public static function normalize(string $host): string
    {
        $host = strtolower(trim($host));
        $host = (string) preg_replace('/:\d+$/', '', $host);
        return rtrim($host, '.');
    }
}
