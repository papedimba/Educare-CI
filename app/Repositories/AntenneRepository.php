<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\Scope;

final class AntenneRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function listInScope(Scope $scope): array
    {
        [$cond, $p] = $scope->sql('id');
        return $this->db->all("SELECT * FROM antennes WHERE $cond ORDER BY is_headquarters DESC, name", $p);
    }

    public function findByUuidInScope(string $uuid, Scope $scope): ?array
    {
        $a = $this->db->one('SELECT * FROM antennes WHERE uuid = ?', [$uuid]);
        return ($a !== null && $scope->allows((int) $a['id'])) ? $a : null;
    }

    public function findById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM antennes WHERE id = ?', [$id]);
    }

    public function establishmentId(): int
    {
        return (int) $this->db->value('SELECT id FROM establishments ORDER BY id LIMIT 1');
    }
}
