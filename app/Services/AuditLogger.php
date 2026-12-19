<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;

/** Journal d'audit append-only. Ne jamais y mettre de mot de passe, secret ou jeton. */
final class AuditLogger
{
    private const REDACT = ['password', 'password_hash', 'mfa_secret', 'token', 'code_hash'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string,mixed>|null $before @param array<string,mixed>|null $after */
    public function log(
        string $action,
        ?int $userId,
        ?string $entityType = null,
        string|int|null $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?int $antenneId = null,
        ?Request $request = null,
    ): void {
        $this->db->insert('audit_logs', [
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'antenne_id' => $antenneId,
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'before_json' => $before === null ? null : json_encode($this->redact($before), JSON_THROW_ON_ERROR),
            'after_json' => $after === null ? null : json_encode($this->redact($after), JSON_THROW_ON_ERROR),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private function redact(array $d): array
    {
        foreach ($d as $k => $v) {
            if (in_array($k, self::REDACT, true)) {
                $d[$k] = '[masqué]';
            } elseif (is_array($v)) {
                $d[$k] = $this->redact($v);
            }
        }
        return $d;
    }
}
