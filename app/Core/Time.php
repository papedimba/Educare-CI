<?php
declare(strict_types=1);

namespace App\Core;

/** Conversion fuseau d'affichage (Africa/Abidjan) <-> UTC (base de données). */
final class Time
{
    public const ZONE = 'Africa/Abidjan';

    /** « 2026-05-04T09:30 » ou « 2026-05-04 09:30 » (heure locale) -> « Y-m-d H:i:s » UTC, ou null si invalide. */
    public static function localToUtc(string $local): ?string
    {
        $local = trim(str_replace('T', ' ', $local));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $local, new \DateTimeZone(self::ZONE));
        if ($d === false || $d->format('Y-m-d H:i') !== $local) {
            return null;
        }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** « Y-m-d H:i:s » UTC -> « Y-m-d H:i » local (pour affichage). */
    public static function local(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        $d = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        return $d->setTimezone(new \DateTimeZone(self::ZONE))->format('Y-m-d H:i');
    }

    /** Valeur pour <input type="datetime-local">. */
    public static function localInput(?string $utc): string
    {
        return $utc === null || $utc === '' ? '' : str_replace(' ', 'T', self::local($utc));
    }
}
