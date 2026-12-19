<?php
declare(strict_types=1);

namespace App\Services\Auth;

final class PasswordHasher
{
    /** @param array<string,int> $options */
    public function __construct(private readonly array $options = [])
    {
    }

    private function algo(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    private function opts(): array
    {
        if ($this->options !== []) {
            return $this->options;
        }
        return $this->algo() === PASSWORD_BCRYPT ? ['cost' => 12] : [];
    }

    public function hash(string $password): string
    {
        return password_hash($password, $this->algo(), $this->opts());
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algo(), $this->opts());
    }
}
