<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\RoleRepository;
use App\Validators\Validator;

final class RoleService
{
    public function __construct(
        private readonly Database $db,
        private readonly RoleRepository $roles,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string,mixed> $in */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $errors = Validator::validate($in, ['label' => 'required|max:120|min:3', 'description' => 'max:255'], ['label' => 'Libellé', 'description' => 'Description']);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $code = 'custom_' . substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', (string) $in['label']) ?: 'role')) ?? 'role', 0, 40) . '_' . substr($uuid, 0, 6);
        $this->db->insert('roles', [
            'uuid' => $uuid, 'code' => $code, 'label' => trim((string) $in['label']),
            'description' => trim((string) ($in['description'] ?? '')) ?: null, 'user_type' => 'STAFF',
            'is_system' => 0, 'requires_mfa' => empty($in['requires_mfa']) ? 0 : 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('role.created', $actor->id, 'role', $uuid, null, ['label' => $in['label']], null, $request);
        return $uuid;
    }

    /**
     * @param list<string> $codes
     */
    public function setPermissions(Actor $actor, string $uuid, array $codes, Request $request): void
    {
        $role = $this->roles->findByUuid($uuid) ?? throw HttpException::notFound();
        if ($role['code'] === 'super_admin') {
            throw new HttpException(403, 'Le rôle Super administrateur n\'est pas modifiable.');
        }
        $known = array_column($this->roles->allPermissions(), 'code');
        $codes = array_values(array_unique(array_filter($codes, 'is_string')));
        if (array_diff($codes, $known) !== []) {
            throw new ValidationException(['permissions' => 'Permission inconnue.']);
        }
        $current = $this->roles->permissionCodes((int) $role['id']);
        // Ne peut ni accorder ni retirer une permission que l'on ne détient pas soi-même.
        $changed = array_merge(array_diff($codes, $current), array_diff($current, $codes));
        if (!$actor->hasAll($changed)) {
            throw new HttpException(403, 'Vous ne pouvez pas modifier des permissions que vous ne détenez pas.');
        }
        $this->db->transaction(function () use ($role, $codes): void {
            $this->roles->setPermissions((int) $role['id'], $codes);
            $this->db->update('roles', ['updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $role['id']]);
        });
        $this->audit->log('role.permissions_changed', $actor->id, 'role', $uuid, ['permissions' => $current], ['permissions' => $codes], null, $request);
    }
}
