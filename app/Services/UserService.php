<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\Auth\PasswordHasher;
use App\Validators\Validator;

final class UserService
{
    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly AntenneRepository $antennes,
        private readonly AccessControl $access,
        private readonly PasswordHasher $hasher,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function temporaryPassword(): string
    {
        $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 16; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $in  email, display_name, roles[] (uuid), antennes[] (uuid ou "ALL")
     * @return array{uuid:string,temporary_password:string}
     */
    public function create(Actor $actor, array $in, Request $request): array
    {
        $errors = Validator::validate($in, [
            'email' => 'required|email|max:190',
            'display_name' => 'required|max:190|min:2',
        ], ['email' => 'E-mail', 'display_name' => 'Nom affiché']);
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        if (!isset($errors['email']) && $this->users->findByEmail($email) !== null) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }
        $roleIds = $this->resolveRoles($actor, (array) ($in['roles'] ?? []), $errors);
        $antenneIds = $this->resolveAntennes($actor, (array) ($in['antennes'] ?? []), $errors);
        if ($roleIds === [] && !isset($errors['roles'])) {
            $errors['roles'] = 'Choisissez au moins un rôle.';
        }
        if ($antenneIds === [] && !isset($errors['antennes'])) {
            $errors['antennes'] = 'Choisissez au moins une antenne.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $temp = self::temporaryPassword();
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($actor, $in, $email, $temp, $uuid, $now, $roleIds, $antenneIds, $request): void {
            $id = $this->db->insert('users', [
                'uuid' => $uuid, 'email' => $email, 'display_name' => trim((string) $in['display_name']),
                'password_hash' => $this->hasher->hash($temp), 'user_type' => 'STAFF', 'status' => 'ACTIVE',
                'must_change_password' => 1, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->users->replaceRoles($id, $roleIds);
            $this->users->replaceAntennes($id, $antenneIds);
            $this->audit->log('user.created', $actor->id, 'user', $uuid, null, [
                'email' => $email, 'roles' => $roleIds, 'antennes' => $antenneIds,
            ], null, $request);
        });
        return ['uuid' => $uuid, 'temporary_password' => $temp];
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, string $uuid, array $in, Request $request): void
    {
        $target = $this->manageable($actor, $uuid);
        $errors = Validator::validate($in, ['display_name' => 'required|max:190|min:2'], ['display_name' => 'Nom affiché']);
        $isSelf = (int) $target['id'] === $actor->id;
        $status = (string) ($in['status'] ?? $target['status']);
        if (!in_array($status, ['ACTIVE', 'DISABLED'], true)) {
            $errors['status'] = 'Statut invalide.';
        }
        if ($isSelf && $status !== 'ACTIVE') {
            $errors['status'] = 'Vous ne pouvez pas désactiver votre propre compte.';
        }
        $roleIds = null;
        $antenneIds = null;
        // pas d'auto-attribution ; un compte parent ne reçoit jamais de rôle ni d'antenne du personnel
        if (!$isSelf && $target['user_type'] === 'STAFF') {
            $roleIds = $this->resolveRoles($actor, (array) ($in['roles'] ?? []), $errors);
            $newAntennes = $this->resolveAntennes($actor, (array) ($in['antennes'] ?? []), $errors);
            // Conserver les antennes du compte hors du périmètre de l'acteur (non visibles par lui)
            $kept = [];
            foreach ($this->users->antennesOf((int) $target['id']) as $a) {
                $aid = $a['antenne_id'] === null ? null : (int) $a['antenne_id'];
                if (!$actor->scope->allows($aid)) {
                    $kept[] = $aid;
                }
            }
            $antenneIds = array_merge($kept, $newAntennes);
            if ($roleIds === [] && !isset($errors['roles'])) {
                $errors['roles'] = 'Choisissez au moins un rôle.';
            }
            if ($antenneIds === [] && !isset($errors['antennes'])) {
                $errors['antennes'] = 'Choisissez au moins une antenne.';
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $before = ['display_name' => $target['display_name'], 'status' => $target['status']];
        $this->db->transaction(function () use ($actor, $target, $in, $status, $roleIds, $antenneIds, $before, $uuid, $request): void {
            $this->db->update('users', [
                'display_name' => trim((string) $in['display_name']), 'status' => $status, 'updated_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $target['id']]);
            if ($roleIds !== null) {
                $this->users->replaceRoles((int) $target['id'], $roleIds);
                $this->users->replaceAntennes((int) $target['id'], $antenneIds ?? []);
                $this->access->flush();
            }
            $this->audit->log('user.updated', $actor->id, 'user', $uuid, $before, [
                'display_name' => trim((string) $in['display_name']), 'status' => $status, 'roles' => $roleIds, 'antennes' => $antenneIds,
            ], null, $request);
        });
    }

    /** @return string nouveau mot de passe temporaire */
    public function resetPassword(Actor $actor, string $uuid, Request $request): string
    {
        $target = $this->manageable($actor, $uuid);
        $temp = self::temporaryPassword();
        $this->db->update('users', [
            'password_hash' => $this->hasher->hash($temp), 'must_change_password' => 1,
            'password_changed_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ], ['id' => $target['id']]);
        $this->audit->log('user.password_reset_by_admin', $actor->id, 'user', $uuid, null, null, null, $request);
        return $temp;
    }

    public function resetMfa(Actor $actor, string $uuid, Request $request): void
    {
        $target = $this->manageable($actor, $uuid);
        $this->db->transaction(function () use ($target): void {
            $this->db->update('users', ['mfa_enabled' => 0, 'mfa_secret' => null, 'mfa_last_step' => 0], ['id' => $target['id']]);
            $this->db->execute('DELETE FROM mfa_backup_codes WHERE user_id = ?', [$target['id']]);
        });
        $this->audit->log('user.mfa_reset_by_admin', $actor->id, 'user', $uuid, null, null, null, $request);
    }

    /**
     * Compte visible dans le périmètre ET pas plus privilégié que l'acteur (anti-escalade).
     * @return array<string,mixed>
     */
    public function manageable(Actor $actor, string $uuid): array
    {
        $target = $this->users->findByUuidInScope($uuid, $actor->scope);
        if ($target === null) {
            throw HttpException::notFound();
        }
        if ((int) $target['id'] !== $actor->id && !$actor->hasAll($this->access->permissionsFor((int) $target['id']))) {
            throw HttpException::forbidden();
        }
        return $target;
    }

    /** @param list<mixed> $uuids @param array<string,string> $errors @return list<int> */
    private function resolveRoles(Actor $actor, array $uuids, array &$errors): array
    {
        $ids = [];
        foreach ($uuids as $u) {
            $role = is_string($u) ? $this->roles->findByUuid($u) : null;
            if ($role === null || $role['user_type'] !== 'STAFF') {
                $errors['roles'] = 'Rôle invalide.';
                continue;
            }
            // On ne peut attribuer que des rôles dont les permissions sont toutes détenues.
            if (!$actor->hasAll($this->roles->permissionCodes((int) $role['id']))) {
                $errors['roles'] = 'Vous ne pouvez pas attribuer un rôle plus privilégié que le vôtre (« ' . $role['label'] . ' »).';
                continue;
            }
            $ids[] = (int) $role['id'];
        }
        return array_values(array_unique($ids));
    }

    /** @param list<mixed> $values uuid d'antenne ou "ALL" @param array<string,string> $errors @return list<int|null> */
    private function resolveAntennes(Actor $actor, array $values, array &$errors): array
    {
        $ids = [];
        foreach ($values as $v) {
            if ($v === 'ALL') {
                if (!$actor->scope->isAll()) {
                    $errors['antennes'] = 'Vous ne pouvez pas donner accès à toutes les antennes.';
                    continue;
                }
                $ids[] = null;
                continue;
            }
            $a = is_string($v) ? $this->antennes->findByUuidInScope($v, $actor->scope) : null;
            if ($a === null) {
                $errors['antennes'] = 'Antenne invalide ou hors de votre périmètre.';
                continue;
            }
            $ids[] = (int) $a['id'];
        }
        return array_values(array_unique($ids, SORT_REGULAR));
    }
}
