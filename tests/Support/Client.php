<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\App;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/** Client HTTP en mémoire : une session par client, jeton CSRF ajouté automatiquement. */
final class Client
{
    public function __construct(public readonly App $app, public readonly Session $session)
    {
    }

    /** @param array<string,mixed> $query */
    public function get(string $path, array $query = []): Response
    {
        return $this->app->handle(new Request('GET', $path, $query, [], ['REMOTE_ADDR' => '10.0.0.1']));
    }

    /** @param array<string,mixed> $data */
    public function post(string $path, array $data = [], bool $csrf = true, string $ip = '10.0.0.1', array $files = []): Response
    {
        if ($csrf && !isset($data['_token'])) {
            $data['_token'] = $this->app->c->get(Csrf::class)->token();
        }
        return $this->app->handle(new Request('POST', $path, [], $data, ['REMOTE_ADDR' => $ip], files: $files));
    }

    /** Pose directement une session authentifiée (sans passer par le formulaire). */
    public function loginAs(array $user): self
    {
        $this->session->set('uid', (int) $user['id']);
        $this->session->set('auth_at', time());
        $this->session->set('last_activity', time());
        return $this;
    }
}
