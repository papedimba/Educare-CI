<?php
declare(strict_types=1);

namespace App\Core;

/** Montants en entiers (unité mineure ; XOF = 1, sans décimales). Jamais de flottant. */
final class Money
{
    public const MAX = 1_000_000_000_000; // 10^12

    /** « 15 000 », « 15000 » -> 15000 ; null si invalide (décimales, signe, lettres, 0 négatif, dépassement). */
    public static function parse(string $s): ?int
    {
        $s = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $s) ?? '';
        if (!preg_match('/^\d{1,13}$/', $s)) {
            return null;
        }
        $v = (int) $s;
        return $v <= self::MAX ? $v : null;
    }

    public static function format(int $amount): string
    {
        return number_format($amount, 0, '', "\u{202F}") . ' FCFA';
    }
}
