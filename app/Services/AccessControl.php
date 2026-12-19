<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Permissions effectives et périmètre d'antennes d'un utilisateur (rôles/antennes valides à l'instant T). */
final class AccessControl
{
    /** @var array<int,list<string>> */
    private array $permCache = [];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<string> */
    public function permissionsFor(int $userId): array
    {
        if (!isset($this->permCache[$userId])) {
            $now = gmdate('Y-m-d H:i:s');
            $rows = $this->db->all(
                'SELECT DISTINCT p.code FROM user_roles ur
                 JOIN role_permissions rp ON rp.role_id = ur.role_id
                 JOIN permissions p ON p.id = rp.permission_id
                 WHERE ur.user_id = ? AND ur.valid_from <= ? AND (ur.valid_to IS NULL OR ur.valid_to > ?)',
                [$userId, $now, $now]
            );
            $this->permCache[$userId] = array_column($rows, 'code');
        }
        return $this->permCache[$userId];
    }

    public function can(int $userId, string $permission): bool
    {
        return in_array($permission, $this->permissionsFor($userId), true);
    }

    public function scopeFor(int $userId): Scope
    {
        $now = gmdate('Y-m-d H:i:s');
        $rows = $this->db->all(
            'SELECT antenne_id FROM user_antennes WHERE user_id = ? AND valid_from <= ? AND (valid_to IS NULL OR valid_to > ?)',
            [$userId, $now, $now]
        );
        $ids = [];
        foreach ($rows as $r) {
            if ($r['antenne_id'] === null) {
                return Scope::all();
            }
            $ids[] = (int) $r['antenne_id'];
        }
        return $ids === [] ? Scope::none() : Scope::of($ids);
    }

    public function requiresMfa(int $userId): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = ? AND r.requires_mfa = 1 AND ur.valid_from <= ? AND (ur.valid_to IS NULL OR ur.valid_to > ?)',
            [$userId, $now, $now]
        );
    }

    public function flush(): void
    {
        $this->permCache = [];
    }
}
