<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class RoleRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->all('SELECT r.*, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count FROM roles r ORDER BY r.user_type, r.label');
    }

    public function findByUuid(string $uuid): ?array
    {
        return $this->db->one('SELECT * FROM roles WHERE uuid = ?', [$uuid]);
    }

    public function findById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM roles WHERE id = ?', [$id]);
    }

    /** @return list<string> */
    public function permissionCodes(int $roleId): array
    {
        return array_column($this->db->all(
            'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? ORDER BY p.code',
            [$roleId]
        ), 'code');
    }

    /** @return list<array<string,mixed>> */
    public function allPermissions(): array
    {
        return $this->db->all('SELECT * FROM permissions ORDER BY code');
    }

    /** @param list<string> $codes */
    public function setPermissions(int $roleId, array $codes): void
    {
        $this->db->execute('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
        foreach (array_unique($codes) as $code) {
            $this->db->execute(
                'INSERT INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE code = ?',
                [$roleId, $code]
            );
        }
    }
}
