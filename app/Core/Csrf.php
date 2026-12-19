<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $t = $this->session->get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            $this->session->set('_csrf', $t);
        }
        return $t;
    }

    public function verify(?string $given): bool
    {
        $t = $this->session->get('_csrf');
        return is_string($t) && $t !== '' && is_string($given) && hash_equals($t, $given);
    }
}
