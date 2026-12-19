<?php
declare(strict_types=1);

namespace App\Services;

/** Utilisateur agissant : identité, permissions et périmètre résolus. */
final class Actor
{
    /** @param list<string> $permissions */
    public function __construct(
        public readonly int $id,
        public readonly array $permissions,
        public readonly Scope $scope,
    ) {
    }

    public function can(string $p): bool
    {
        return in_array($p, $this->permissions, true);
    }

    /** @param list<string> $codes */
    public function hasAll(array $codes): bool
    {
        return array_diff($codes, $this->permissions) === [];
    }
}
