<?php
declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\UserRepository;
use App\Services\AccessControl;
use App\Services\AuditLogger;

final class AuthService
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly PasswordPolicy $policy,
        private readonly RateLimiter $limiter,
        private readonly AccessControl $access,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array{status:'ok'|'mfa'|'invalid'|'locked',user:?array<string,mixed>}
     */
    public function attempt(string $email, string $password, Request $request): array
    {
        $email = mb_strtolower(trim($email));
        if ($this->limiter->isLocked($email, $request->ip())) {
            return ['status' => 'locked', 'user' => null];
        }
        $user = $this->users->findByEmail($email);
        // Temps constant : on vérifie toujours un hash, même si le compte n'existe pas.
        self::$dummyHash ??= $this->hasher->hash('dummy-password-for-timing');
        $ok = $this->hasher->verify($password, $user['password_hash'] ?? self::$dummyHash);
        if ($user === null || !$ok || $user['status'] !== 'ACTIVE') {
            $this->limiter->record($email, $request->ip(), false);
            $this->audit->log('auth.login_failed', $user['id'] ?? null, 'user', $user['id'] ?? null, null, null, null, $request);
            return ['status' => 'invalid', 'user' => null];
        }
        if ($this->hasher->needsRehash($user['password_hash'])) {
            $this->db->update('users', ['password_hash' => $this->hasher->hash($password)], ['id' => $user['id']]);
        }
        if ((int) $user['mfa_enabled'] === 1) {
            return ['status' => 'mfa', 'user' => $user];
        }
        $this->limiter->record($email, $request->ip(), true);
        return ['status' => 'ok', 'user' => $user];
    }

    /** Vérifie un code TOTP (anti-rejeu) ou un code de secours à usage unique. */
    public function verifyMfa(array $user, string $code, Request $request): bool
    {
        $email = (string) $user['email'];
        if ($this->limiter->isLocked($email, $request->ip())) {
            return false;
        }
        $ok = false;
        $fresh = $this->users->findById((int) $user['id']);
        if ($fresh !== null && $fresh['mfa_secret'] !== null) {
            $secret = $this->crypto->decrypt((string) $fresh['mfa_secret'], 'mfa');
            $step = Totp::verify($secret, $code, time(), 1, (int) $fresh['mfa_last_step']);
            if ($step !== null) {
                // Mise à jour atomique : un même code ne peut servir deux fois.
                $ok = $this->db->execute('UPDATE users SET mfa_last_step = ? WHERE id = ? AND mfa_last_step < ?', [$step, $user['id'], $step]) === 1;
            }
        }
        if (!$ok) {
            $ok = $this->useBackupCode((int) $user['id'], $code);
        }
        $this->limiter->record($email, $request->ip(), $ok);
        $this->audit->log($ok ? 'auth.mfa_ok' : 'auth.mfa_failed', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        return $ok;
    }

    private function useBackupCode(int $userId, string $code): bool
    {
        $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');
        if (strlen($norm) !== 8) {
            return false;
        }
        return $this->db->execute(
            'UPDATE mfa_backup_codes SET used_at = ? WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
            [gmdate('Y-m-d H:i:s'), $userId, hash('sha256', $norm)]
        ) === 1;
    }

    public function completeLogin(Session $session, array $user, Request $request): void
    {
        $session->regenerate();
        $session->forget('pre_uid');
        $session->forget('pre_at');
        $session->set('uid', (int) $user['id']);
        $session->set('auth_at', time());
        $session->set('last_activity', time());
        $this->db->update('users', ['last_login_at' => gmdate('Y-m-d H:i:s')], ['id' => $user['id']]);
        $this->audit->log('auth.login', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
    }

    public function logout(Session $session, ?int $userId, Request $request): void
    {
        if ($userId !== null) {
            $this->audit->log('auth.logout', $userId, 'user', $userId, null, null, null, $request);
        }
        $session->clear();
    }

    /** @return array{secret:string,uri:string} */
    public function beginMfaSetup(Session $session, array $user): array
    {
        $secret = $session->get('mfa_setup_secret');
        if (!is_string($secret)) {
            $secret = Totp::generateSecret();
            $session->set('mfa_setup_secret', $secret);
        }
        return ['secret' => $secret, 'uri' => Totp::uri($secret, (string) $user['email'])];
    }

    /** @return list<string>|null codes de secours en clair (affichés une seule fois), null si code invalide */
    public function confirmMfaSetup(Session $session, array $user, string $code, Request $request): ?array
    {
        $secret = $session->get('mfa_setup_secret');
        if (!is_string($secret)) {
            return null;
        }
        $step = Totp::verify($secret, $code, time(), 1, 0);
        if ($step === null) {
            return null;
        }
        $codes = [];
        $this->db->transaction(function () use ($user, $secret, $step, &$codes): void {
            $this->db->update('users', [
                'mfa_secret' => $this->crypto->encrypt($secret, 'mfa'),
                'mfa_enabled' => 1,
                'mfa_last_step' => $step,
            ], ['id' => $user['id']]);
            $codes = $this->newBackupCodes((int) $user['id']);
        });
        $session->forget('mfa_setup_secret');
        $this->audit->log('auth.mfa_enabled', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        return $codes;
    }

    /** Remplace tous les codes de secours. À appeler dans une transaction. @return list<string> codes en clair */
    private function newBackupCodes(int $userId): array
    {
        $this->db->execute('DELETE FROM mfa_backup_codes WHERE user_id = ?', [$userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $raw = bin2hex(random_bytes(4));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4);
            $this->db->insert('mfa_backup_codes', ['user_id' => $userId, 'code_hash' => hash('sha256', $raw)]);
        }
        return $codes;
    }

    /** Re-saisie du mot de passe avant de toucher à la double authentification (limitée comme la connexion). */
    public function confirmPassword(array $user, string $password, Request $request): bool
    {
        $email = (string) $user['email'];
        if ($this->limiter->isLocked($email, $request->ip())) {
            return false;
        }
        $ok = $this->hasher->verify($password, (string) $user['password_hash']);
        $this->limiter->record($email, $request->ip(), $ok);
        return $ok;
    }

    public function mfaRequired(int $userId): bool
    {
        return $this->access->requiresMfa($userId);
    }

    private const ADMIN_ROLES = ['super_admin', 'directeur_general', 'directeur_antenne', 'administrateur'];

    /**
     * Page Rôles ou commande serveur (décision de la direction, temporaire) : la 2FA des rôles d'administration n'est plus exigée et celle de leurs comptes
     * est désactivée ; `$required` la rend à nouveau obligatoire (les comptes la réactivent à la connexion). @return int comptes désactivés
     */
    public function setAdminMfa(bool $required, ?int $actorId = null): int
    {
        $in = "'" . implode("','", self::ADMIN_ROLES) . "'";
        return $this->db->transaction(function () use ($required, $in, $actorId): int {
            // « administrateur » n'a jamais été soumis à l'obligation
            $this->db->execute("UPDATE roles SET requires_mfa = ? WHERE code IN ($in) AND code <> 'administrateur'", [$required ? 1 : 0]);
            $done = 0;
            if (!$required) {
                $users = $this->db->all("SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
                    WHERE u.mfa_enabled = 1 AND r.code IN ($in) AND (ur.valid_to IS NULL OR ur.valid_to > UTC_TIMESTAMP())");
                foreach ($users as $u) {
                    $this->db->update('users', ['mfa_enabled' => 0, 'mfa_secret' => null, 'mfa_last_step' => 0], ['id' => $u['id']]);
                    $this->db->execute('DELETE FROM mfa_backup_codes WHERE user_id = ?', [$u['id']]);
                    $this->audit->log('auth.mfa_disabled_for_admins', $actorId, 'user', $u['id']);
                    $done++;
                }
            }
            $this->audit->log($required ? 'auth.admin_mfa_required' : 'auth.admin_mfa_optional', $actorId, 'role', 'admins', null, ['accounts_disabled' => $done]);
            return $done;
        });
    }

    public function adminMfaRequired(): bool
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM roles WHERE requires_mfa = 1 AND code IN ('super_admin', 'directeur_general', 'directeur_antenne')") > 0;
    }

    public function remainingBackupCodes(int $userId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM mfa_backup_codes WHERE user_id = ? AND used_at IS NULL', [$userId]);
    }

    /** @return list<string> */
    public function regenerateBackupCodes(array $user, Request $request): array
    {
        $codes = $this->db->transaction(fn (): array => $this->newBackupCodes((int) $user['id']));
        $this->audit->log('auth.mfa_codes_renewed', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        return $codes;
    }

    /** Désactivation par la personne elle-même ; refusée si l'un de ses rôles l'exige. */
    public function disableMfa(array $user, Request $request): bool
    {
        if ($this->access->requiresMfa((int) $user['id'])) {
            return false;
        }
        $this->db->transaction(function () use ($user): void {
            $this->db->update('users', ['mfa_enabled' => 0, 'mfa_secret' => null, 'mfa_last_step' => 0], ['id' => $user['id']]);
            $this->db->execute('DELETE FROM mfa_backup_codes WHERE user_id = ?', [$user['id']]);
        });
        $this->audit->log('auth.mfa_disabled', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        return true;
    }

    /** @return list<string> erreurs */
    public function changePassword(Session $session, array $user, string $new, ?string $current, Request $request): array
    {
        if ($current !== null && !$this->hasher->verify($current, (string) $user['password_hash'])) {
            return ['Le mot de passe actuel est incorrect.'];
        }
        if ($this->hasher->verify($new, (string) $user['password_hash'])) {
            return ['Le nouveau mot de passe doit être différent de l\'ancien.'];
        }
        $errors = $this->policy->validate($new, (string) $user['email'], (string) $user['display_name']);
        if ($errors !== []) {
            return $errors;
        }
        $this->db->update('users', [
            'password_hash' => $this->hasher->hash($new),
            'must_change_password' => 0,
            'password_changed_at' => gmdate('Y-m-d H:i:s'),
        ], ['id' => $user['id']]);
        $this->audit->log('auth.password_changed', (int) $user['id'], 'user', $user['id'], null, null, null, $request);
        // Invalide les autres sessions (comparées à password_changed_at) tout en gardant celle-ci.
        $session->regenerate();
        $session->set('auth_at', time() + 1);
        return [];
    }
}
