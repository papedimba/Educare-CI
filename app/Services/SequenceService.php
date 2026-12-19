<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Numérotation continue sans trou : incrément verrouillé dans la transaction de l'appelant. */
final class SequenceService
{
    public function __construct(private readonly Database $db)
    {
    }

    public function next(string $scope, int $year): int
    {
        return $this->db->transaction(function () use ($scope, $year): int {
            $this->db->execute('INSERT IGNORE INTO sequences (scope, seq_year, last_value) VALUES (?, ?, 0)', [$scope, $year]);
            $this->db->one('SELECT last_value FROM sequences WHERE scope = ? AND seq_year = ? FOR UPDATE', [$scope, $year]);
            $this->db->execute('UPDATE sequences SET last_value = last_value + 1 WHERE scope = ? AND seq_year = ?', [$scope, $year]);
            return (int) $this->db->value('SELECT last_value FROM sequences WHERE scope = ? AND seq_year = ?', [$scope, $year]);
        });
    }
}
