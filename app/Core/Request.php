<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string,mixed> Attributs posés par les middlewares (utilisateur, permissions, périmètre…) */
    public array $attributes = [];
    /** @var array<string,string> Paramètres de route */
    public array $params = [];

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $post
     * @param array<string,string> $server
     * @param array<string,string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $server = [],
        public readonly array $cookies = [],
        /** @var array<string,array{name?:string,tmp_name?:string,size?:int,error?:int}> */
        public readonly array $files = [],
        /** Corps brut (signature des webhooks) */
        public readonly string $body = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            '/' . trim($path, '/'),
            $_GET,
            $_POST,
            $_SERVER,
            $_COOKIE,
            $_FILES,
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' && str_starts_with($path, '/webhooks/') ? (string) file_get_contents('php://input', false, null, 0, 262144) : ''
        );
    }

    /** Même requête avec une autre adresse (réécriture interne). */
    public function withPath(string $path): self
    {
        return new self($this->method, $path, $this->query, $this->post, $this->server, $this->cookies, $this->files, $this->body);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $this->query[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);
        return is_scalar($v) ? trim((string) $v) : $default;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') !== '' && ($this->server['HTTPS'] ?? '') !== 'off'
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public function attr(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
