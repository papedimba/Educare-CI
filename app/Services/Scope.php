<?php
declare(strict_types=1);

namespace App\Services;

/** Périmètre d'antennes d'un utilisateur. Obligatoire dans toute requête de liste métier. */
final class Scope
{
    /** @param list<int> $antenneIds */
    private function __construct(private readonly bool $all, private readonly array $antenneIds)
    {
    }

    public static function all(): self { return new self(true, []); }

    /** @param list<int> $ids */
    public static function of(array $ids): self { return new self(false, array_values(array_unique(array_map('intval', $ids)))); }

    public static function none(): self { return new self(false, []); }

    public function isAll(): bool { return $this->all; }

    /** @return list<int> */
    public function ids(): array { return $this->antenneIds; }

    public function allows(?int $antenneId): bool
    {
        if ($this->all) {
            return true;
        }
        return $antenneId !== null && in_array($antenneId, $this->antenneIds, true);
    }

    /**
     * Fragment SQL filtrant une colonne d'antenne. Valeurs liées, jamais concaténées.
     * @return array{0:string,1:list<int>}
     */
    public function sql(string $column): array
    {
        if ($this->all) {
            return ['1=1', []];
        }
        if ($this->antenneIds === []) {
            return ['1=0', []];
        }
        return [$column . ' IN (' . implode(',', array_fill(0, count($this->antenneIds), '?')) . ')', $this->antenneIds];
    }
}
