<?php
declare(strict_types=1);

namespace App\Core;

/** Journal technique. Ne jamais y mettre de donnée personnelle ni de secret. */
final class Logger
{
    public function __construct(private readonly string $dir)
    {
    }

    /** @param array<string,scalar|null> $context */
    public function log(string $level, string $message, array $context = []): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0750, true);
        }
        $line = sprintf("[%s] %s: %s %s\n", gmdate('c'), strtoupper($level), $message, $context ? json_encode($context) : '');
        @file_put_contents($this->dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    public function error(string $m, array $c = []): void { $this->log('error', $m, $c); }
    public function warning(string $m, array $c = []): void { $this->log('warning', $m, $c); }
    public function info(string $m, array $c = []): void { $this->log('info', $m, $c); }
}
