<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\Scope;

final class UserRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public function findById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** Un utilisateur n'est visible que s'il partage une antenne avec le périmètre (ou périmètre global). */
    public function findByUuidInScope(string $uuid, Scope $scope): ?array
    {
        $u = $this->db->one('SELECT * FROM users WHERE uuid = ?', [$uuid]);
        if ($u === null) {
            return null;
        }
        return $this->isVisible((int) $u['id'], $scope) ? $u : null;
    }

    public function isVisible(int $userId, Scope $scope): bool
    {
        if ($scope->isAll()) {
            return true;
        }
        [$cond, $params] = $scope->sql('antenne_id');
        $now = gmdate('Y-m-d H:i:s');
        return (bool) $this->db->value(
            "SELECT COUNT(*) FROM user_antennes WHERE user_id = ? AND valid_from <= ? AND (valid_to IS NULL OR valid_to > ?) AND $cond",
            [$userId, $now, $now, ...$params]
        );
    }

    /** @return array{rows:list<array<string,mixed>>,total:int} */
    public function search(Scope $scope, string $q, int $limit, int $offset): array
    {
        $where = ['1=1'];
        $params = [];
        if (!$scope->isAll()) {
            [$cond, $p] = $scope->sql('ua.antenne_id');
            $now = gmdate('Y-m-d H:i:s');
            $where[] = "EXISTS (SELECT 1 FROM user_antennes ua WHERE ua.user_id = u.id AND ua.valid_from <= ? AND (ua.valid_to IS NULL OR ua.valid_to > ?) AND $cond)";
            array_push($params, $now, $now, ...$p);
        }
        if ($q !== '') {
            $where[] = '(u.display_name LIKE ? OR u.email LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $w = implode(' AND ', $where);
        $total = (int) $this->db->value("SELECT COUNT(*) FROM users u WHERE $w", $params);
        $rows = $this->db->all(
            "SELECT u.uuid, u.email, u.display_name, u.status, u.mfa_enabled, u.last_login_at, u.user_type,
             (SELECT GROUP_CONCAT(r.label ORDER BY r.label SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id
              WHERE ur.user_id = u.id AND (ur.valid_to IS NULL OR ur.valid_to > UTC_TIMESTAMP())) AS role_labels
             FROM users u WHERE $w ORDER BY u.display_name LIMIT $limit OFFSET $offset",
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** @return list<array<string,mixed>> */
    public function rolesOf(int $userId): array
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->all(
            'SELECT r.id, r.uuid, r.code, r.label FROM user_roles ur JOIN roles r ON r.id = ur.role_id
             WHERE ur.user_id = ? AND ur.valid_from <= ? AND (ur.valid_to IS NULL OR ur.valid_to > ?) ORDER BY r.label',
            [$userId, $now, $now]
        );
    }

    /** @return list<array<string,mixed>> antennes actives de l'utilisateur ; id NULL = toutes */
    public function antennesOf(int $userId): array
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->all(
            'SELECT ua.antenne_id, a.uuid, a.name FROM user_antennes ua LEFT JOIN antennes a ON a.id = ua.antenne_id
             WHERE ua.user_id = ? AND ua.valid_from <= ? AND (ua.valid_to IS NULL OR ua.valid_to > ?)',
            [$userId, $now, $now]
        );
    }

    /** Clôture les affectations de rôles (historisation) puis crée les nouvelles. @param list<int> $roleIds */
    public function replaceRoles(int $userId, array $roleIds): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $current = array_map(static fn ($r) => (int) $r['id'], $this->rolesOf($userId));
        foreach (array_diff($current, $roleIds) as $rid) {
            $this->db->execute('UPDATE user_roles SET valid_to = ? WHERE user_id = ? AND role_id = ? AND valid_to IS NULL', [$now, $userId, $rid]);
        }
        foreach (array_diff($roleIds, $current) as $rid) {
            $this->db->insert('user_roles', ['user_id' => $userId, 'role_id' => $rid, 'valid_from' => $now]);
        }
    }

    /** @param list<int|null> $antenneIds null = toutes les antennes */
    public function replaceAntennes(int $userId, array $antenneIds): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE user_antennes SET valid_to = ? WHERE user_id = ? AND valid_to IS NULL', [$now, $userId]);
        foreach ($antenneIds as $aid) {
            $this->db->insert('user_antennes', ['user_id' => $userId, 'antenne_id' => $aid, 'valid_from' => $now]);
        }
    }
}
