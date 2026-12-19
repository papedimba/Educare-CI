<?php
declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Database;

/** Limitation des tentatives de connexion par compte et par IP (fenêtre glissante). */
final class RateLimiter
{
    public function __construct(
        private readonly Database $db,
        private readonly int $maxPerAccount = 5,
        private readonly int $maxPerIp = 30,
        private readonly int $windowMinutes = 15,
    ) {
    }

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function isLocked(string $email, string $ip): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - $this->windowMinutes * 60);
        $eh = self::emailHash($email);
        // Échecs du compte depuis le dernier succès, dans la fenêtre
        $lastSuccess = $this->db->value('SELECT MAX(created_at) FROM login_attempts WHERE email_hash = ? AND success = 1', [$eh]);
        $from = ($lastSuccess !== null && $lastSuccess > $since) ? (string) $lastSuccess : $since;
        $acc = (int) $this->db->value('SELECT COUNT(*) FROM login_attempts WHERE email_hash = ? AND success = 0 AND created_at >= ?', [$eh, $from]);
        if ($acc >= $this->maxPerAccount) {
            return true;
        }
        $ipFails = (int) $this->db->value('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND success = 0 AND created_at >= ?', [$ip, $since]);
        return $ipFails >= $this->maxPerIp;
    }

    public function record(string $email, string $ip, bool $success): void
    {
        $this->db->insert('login_attempts', [
            'email_hash' => self::emailHash($email),
            'ip' => substr($ip, 0, 45),
            'success' => $success ? 1 : 0,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
