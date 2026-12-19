<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;
use App\Repositories\UserRepository;
use App\Services\Actor;
use App\Services\Auth\PasswordHasher;
use App\Services\Auth\PasswordPolicy;
use App\Services\AuditLogger;
use App\Services\Mailer;

/** Invitation par le secrétariat (lien à usage unique, jeton haché, expiration) puis activation du compte parent par le parent lui-même. */
final class InvitationService
{
    public const TTL_HOURS = 72;

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
        private readonly PasswordPolicy $policy,
        private readonly Mailer $mailer,
        private readonly AuditLogger $audit,
        private readonly string $baseUrl,
    ) {
    }

    public function invite(Actor $actor, string $childUuid, string $linkUuid, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw \App\Exceptions\HttpException::notFound();
        $link = $this->db->one(
            'SELECT cg.*, g.id AS gid, g.email, g.user_id, g.first_name, g.last_name FROM child_guardians cg JOIN guardians g ON g.id = cg.guardian_id WHERE cg.uuid = ? AND cg.child_id = ?',
            [$linkUuid, $child['id']]
        ) ?? throw \App\Exceptions\HttpException::notFound();
        $email = mb_strtolower(trim((string) $link['email']));
        if ($link['valid_to'] !== null) {
            throw new ValidationException(['link' => 'Ce lien est clos : aucune invitation possible.']);
        }
        if ($link['user_id'] !== null) {
            throw new ValidationException(['link' => 'Ce responsable a déjà un compte du portail.']);
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException(['email' => "Ce responsable n'a pas d'adresse e-mail valide : renseignez-la d'abord."]);
        }
        if ($this->users->findByEmail($email) !== null) {
            throw new ValidationException(['email' => 'Cette adresse est déjà utilisée par un autre compte.']);
        }
        $token = bin2hex(random_bytes(32));
        $this->db->transaction(function () use ($actor, $link, $email, $token, $child, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            $this->db->execute('UPDATE guardian_invitations SET used_at = ? WHERE guardian_id = ? AND used_at IS NULL', [$now, $link['gid']]); // une seule invitation vivante
            $uuid = Uuid::v4();
            $this->db->insert('guardian_invitations', [
                'uuid' => $uuid, 'guardian_id' => $link['gid'], 'email' => $email, 'token_hash' => hash('sha256', $token),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL_HOURS * 3600), 'created_by' => $actor->id, 'created_at' => $now,
            ]);
            $this->audit->log('portal.invited', $actor->id, 'guardian_invitation', $uuid, null, ['child' => $child['uuid']], (int) $child['current_antenne_id'], $request);
            try {
                $this->mailer->send($email, 'Invitation à votre espace parent EDUCARE CI',
                    "Bonjour,\n\nVous êtes invité(e) à créer votre espace parent (valable " . self::TTL_HOURS . " heures, lien à usage unique) :\n"
                    . rtrim($this->baseUrl, '/') . '/portal/activate/' . $token . "\n\nSi vous n'attendiez pas ce message, ignorez-le.");
            } catch (\Throwable) {
                throw new ValidationException(['email' => "L'e-mail n'a pas pu être envoyé (messagerie indisponible). Aucune invitation n'a été créée."]);
            }
        });
    }

    /** @return array<string,mixed>|null */
    public function find(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        return $this->db->one(
            'SELECT i.*, g.first_name, g.last_name, g.user_id FROM guardian_invitations i JOIN guardians g ON g.id = i.guardian_id
             WHERE i.token_hash = ? AND i.used_at IS NULL AND i.expires_at > ? AND g.user_id IS NULL',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s')]
        );
    }

    /** @return list<string> erreurs (vide = compte créé) */
    public function activate(string $token, string $password, string $confirm, Request $request): array
    {
        $inv = $this->find($token);
        if ($inv === null) {
            return ['Ce lien est invalide ou expiré. Demandez une nouvelle invitation au secrétariat.'];
        }
        if ($password !== $confirm) {
            return ['Les deux mots de passe ne correspondent pas.'];
        }
        $name = trim($inv['first_name'] . ' ' . $inv['last_name']);
        $errors = $this->policy->validate($password, (string) $inv['email'], $name);
        if ($errors !== []) {
            return $errors;
        }
        if ($this->users->findByEmail((string) $inv['email']) !== null) {
            return ['Cette adresse est déjà utilisée par un autre compte.'];
        }
        $role = $this->db->one("SELECT id FROM roles WHERE code = 'parent'");
        if ($role === null) {
            return ['Configuration incomplète (rôle parent absent). Contactez le secrétariat.'];
        }
        $this->db->transaction(function () use ($inv, $name, $password, $role, $request): void {
            $now = gmdate('Y-m-d H:i:s');
            if ($this->db->execute('UPDATE guardian_invitations SET used_at = ? WHERE id = ? AND used_at IS NULL', [$now, $inv['id']]) !== 1) {
                throw new \RuntimeException('Invitation déjà utilisée.');
            }
            $uid = $this->db->insert('users', [
                'uuid' => Uuid::v4(), 'email' => $inv['email'], 'display_name' => $name, 'password_hash' => $this->hasher->hash($password),
                'user_type' => 'GUARDIAN', 'status' => 'ACTIVE', 'must_change_password' => 0,
                'created_by' => $inv['created_by'], 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->users->replaceRoles($uid, [(int) $role['id']]);
            $this->db->update('guardians', ['user_id' => $uid, 'updated_at' => $now], ['id' => $inv['guardian_id']]);
            $this->audit->log('portal.activated', $uid, 'user', (string) $uid, null, ['guardian' => $inv['guardian_id']], null, $request);
        });
        return [];
    }
}
