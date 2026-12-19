<?php
declare(strict_types=1);

namespace App\Services\Auth;

final class PasswordPolicy
{
    private const COMMON = [
        'password', 'motdepasse', 'azerty', 'qwerty', '123456', '12345678', 'abcdef', 'educare', 'cespsy',
        'abidjan', 'cotedivoire', 'bienvenue', 'welcome', 'admin', 'letmein', 'iloveyou', 'soleil', 'football',
    ];

    public const MIN_LENGTH = 12;

    /** @return list<string> messages d'erreur (vide si valide) */
    public function validate(string $password, string $email = '', string $name = ''): array
    {
        $errors = [];
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $errors[] = 'Le mot de passe doit contenir au moins ' . self::MIN_LENGTH . ' caractères.';
        }
        if (mb_strlen($password) > 200) {
            $errors[] = 'Le mot de passe est trop long.';
        }
        $lower = mb_strtolower($password);
        $compact = preg_replace('/[^a-z0-9]/', '', $lower) ?? $lower;
        foreach (self::COMMON as $w) {
            if (str_contains($compact, $w)) {
                $errors[] = 'Le mot de passe est trop courant ou prévisible.';
                break;
            }
        }
        if (count(array_unique(mb_str_split($password))) < 5) {
            $errors[] = 'Le mot de passe est trop répétitif.';
        }
        $local = mb_strtolower(explode('@', $email)[0] ?? '');
        if ($local !== '' && mb_strlen($local) >= 4 && str_contains($lower, $local)) {
            $errors[] = 'Le mot de passe ne doit pas contenir votre identifiant.';
        }
        return array_values(array_unique($errors));
    }
}
