<?php
declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Database;
use App\Core\Request;
use App\Repositories\UserRepository;
use App\Services\AuditLogger;
use App\Services\Mailer;

final class PasswordResetService
{
    public const TTL_MINUTES = 60;

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly PasswordPolicy $policy,
        private readonly Mailer $mailer,
        private readonly AuditLogger $audit,
        private readonly string $baseUrl,
    ) {
    }

    /** Ne révèle jamais si l'adresse existe. */
    public function request(string $email, Request $request): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || $user['status'] !== 'ACTIVE') {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $this->db->execute('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [gmdate('Y-m-d H:i:s'), $user['id']]);
        $this->db->insert('password_resets', [
            'user_id' => $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('auth.reset_requested', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        $this->mailer->send(
            (string) $user['email'],
            'Réinitialisation de votre mot de passe EDUCARE CI',
            "Pour choisir un nouveau mot de passe (valable " . self::TTL_MINUTES . " minutes) :\n" . rtrim($this->baseUrl, '/') . '/password/reset/' . $token
        );
    }

    public function isValid(string $token): bool
    {
        return $this->find($token) !== null;
    }

    /** @return list<string> erreurs */
    public function reset(string $token, string $new, Request $request): array
    {
        $row = $this->find($token);
        if ($row === null) {
            return ['Ce lien est invalide ou expiré.'];
        }
        $user = $this->users->findById((int) $row['user_id']);
        if ($user === null || $user['status'] !== 'ACTIVE') {
            return ['Ce lien est invalide ou expiré.'];
        }
        $errors = $this->policy->validate($new, (string) $user['email'], (string) $user['display_name']);
        if ($errors !== []) {
            return $errors;
        }
        $this->db->transaction(function () use ($row, $user, $new): void {
            // Usage unique, atomique
            if ($this->db->execute('UPDATE password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL', [gmdate('Y-m-d H:i:s'), $row['id']]) !== 1) {
                throw new \RuntimeException('Jeton déjà utilisé.');
            }
            $this->db->update('users', [
                'password_hash' => $this->hasher->hash($new),
                'must_change_password' => 0,
                'password_changed_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $user['id']]);
        });
        $this->audit->log('auth.password_reset', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        return [];
    }

    /** @return array<string,mixed>|null */
    private function find(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        return $this->db->one(
            'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s')]
        );
    }
}
