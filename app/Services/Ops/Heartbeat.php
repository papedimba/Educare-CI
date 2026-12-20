<?php
declare(strict_types=1);

namespace App\Services\Ops;

/** Dernier passage réussi des tâches cron (fichiers dans storage/cache/heartbeat) + mode maintenance. */
final class Heartbeat
{
    public function __construct(private readonly string $storage)
    {
    }

    public function beat(string $task): void
    {
        $d = $this->storage . '/cache/heartbeat';
        if (!is_dir($d)) {
            mkdir($d, 0750, true);
        }
        file_put_contents($d . '/' . preg_replace('/[^a-z0-9:_-]/i', '_', $task), (string) time());
    }

    public function last(string $task): ?int
    {
        $f = $this->storage . '/cache/heartbeat/' . preg_replace('/[^a-z0-9:_-]/i', '_', $task);
        return is_file($f) ? (int) file_get_contents($f) : null;
    }

    public function maintenanceOn(): void
    {
        file_put_contents($this->storage . '/maintenance.flag', (string) time());
    }

    public function maintenanceOff(): void
    {
        @unlink($this->storage . '/maintenance.flag');
    }

    public function maintenance(): bool
    {
        return is_file($this->storage . '/maintenance.flag');
    }
}
