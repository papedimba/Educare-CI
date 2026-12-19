<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\Scope;

final class ChildRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{rows:list<array<string,mixed>>,total:int} */
    public function search(Scope $scope, string $q, string $status, int $limit, int $offset): array
    {
        [$cond, $params] = $scope->sql('c.current_antenne_id');
        $where = [$cond];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(c.last_name LIKE ? OR c.first_name LIKE ? OR c.matricule LIKE ? OR CONCAT(c.first_name, " ", c.last_name) LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if ($status !== '') {
            $where[] = 'c.status = ?';
            $params[] = $status;
        }
        $w = implode(' AND ', $where);
        $total = (int) $this->db->value("SELECT COUNT(*) FROM children c WHERE $w", $params);
        $rows = $this->db->all(
            "SELECT c.uuid, c.matricule, c.last_name, c.first_name, c.birth_date, c.sex, c.status, a.name AS antenne_name
             FROM children c JOIN antennes a ON a.id = c.current_antenne_id WHERE $w
             ORDER BY c.last_name, c.first_name LIMIT $limit OFFSET $offset",
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<string,mixed>|null null si inexistant OU hors périmètre (indiscernables). */
    public function findByUuidInScope(string $uuid, Scope $scope, bool $lock = false): ?array
    {
        $c = $this->db->one('SELECT * FROM children WHERE uuid = ?' . ($lock ? ' FOR UPDATE' : ''), [$uuid]);
        return ($c !== null && $scope->allows((int) $c['current_antenne_id'])) ? $c : null;
    }

    public function findById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    public function identityExists(string $last, string $first, string $birth, ?int $excludeId = null): bool
    {
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM children WHERE LOWER(last_name) = ? AND LOWER(first_name) = ? AND birth_date = ?' . ($excludeId ? ' AND id <> ' . (int) $excludeId : ''),
            [mb_strtolower($last), mb_strtolower($first), $birth]
        );
    }

    /** @return list<array<string,mixed>> */
    public function statusHistory(int $childId): array
    {
        return $this->db->all(
            'SELECT h.*, u.display_name FROM child_status_history h LEFT JOIN users u ON u.id = h.decided_by WHERE h.child_id = ? ORDER BY h.id DESC',
            [$childId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function enrollments(int $childId): array
    {
        return $this->db->all(
            'SELECT e.*, y.label AS year_label, a.name AS antenne_name, g.name AS group_name
             FROM enrollments e JOIN school_years y ON y.id = e.school_year_id JOIN antennes a ON a.id = e.antenne_id
             LEFT JOIN classes_groups g ON g.id = e.class_group_id WHERE e.child_id = ? ORDER BY y.start_date DESC, e.id DESC',
            [$childId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function transfers(int $childId): array
    {
        return $this->db->all(
            'SELECT t.*, fa.name AS from_name, ta.name AS to_name, ur.display_name AS requester, ud.display_name AS decider
             FROM child_transfers t JOIN antennes fa ON fa.id = t.from_antenne_id JOIN antennes ta ON ta.id = t.to_antenne_id
             JOIN users ur ON ur.id = t.requested_by LEFT JOIN users ud ON ud.id = t.decided_by
             WHERE t.child_id = ? ORDER BY t.id DESC',
            [$childId]
        );
    }

    /** @return array<string,int> effectifs par statut dans le périmètre */
    public function countByStatus(Scope $scope): array
    {
        [$cond, $p] = $scope->sql('current_antenne_id');
        $out = [];
        foreach ($this->db->all("SELECT status, COUNT(*) AS n FROM children WHERE $cond GROUP BY status", $p) as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
