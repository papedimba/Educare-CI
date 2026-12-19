<?php
declare(strict_types=1);

namespace App\Core;

/** Session applicative. Mode tableau (tests) ou session PHP (production). */
final class Session
{
    /** @var array<string,mixed> */
    private array $data;
    private bool $native = false;
    public int $regenerations = 0;

    /** @param array<string,mixed> $data */
    public function __construct(array $data = [])
    {
        $this->data = $data;
    }

    public function startNative(string $savePath, bool $secure, string $name = 'EDUCARESID'): void
    {
        if (!is_dir($savePath)) {
            mkdir($savePath, 0700, true);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '43200');
        session_save_path($savePath);
        session_name($name);
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        $this->native = true;
        $this->data = &$_SESSION;
    }

    public function get(string $k, mixed $default = null): mixed { return $this->data[$k] ?? $default; }
    public function set(string $k, mixed $v): void { $this->data[$k] = $v; }
    public function has(string $k): bool { return isset($this->data[$k]); }
    public function forget(string $k): void { unset($this->data[$k]); }

    public function flash(string $type, string $message): void
    {
        $this->data['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public function pullFlash(): array
    {
        $f = $this->data['_flash'] ?? [];
        unset($this->data['_flash']);
        return $f;
    }

    public function regenerate(): void
    {
        $this->regenerations++;
        if ($this->native) {
            session_regenerate_id(true);
        }
    }

    public function clear(): void
    {
        if ($this->native) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $this->data = [];
        }
        $this->regenerations++;
    }
}
