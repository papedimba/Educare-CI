<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Conteneur minimal : fabriques paresseuses, instances partagées. */
final class Container
{
    /** @var array<string,callable(self):object> */
    private array $factories = [];
    /** @var array<string,object> */
    private array $instances = [];

    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $obj): void
    {
        $this->instances[$id] = $obj;
    }

    /** @template T of object @param class-string<T> $id @return T */
    public function get(string $id): object
    {
        if (!isset($this->instances[$id])) {
            if (!isset($this->factories[$id])) {
                throw new RuntimeException("Service non enregistré : $id");
            }
            $this->instances[$id] = ($this->factories[$id])($this);
        }
        return $this->instances[$id];
    }
}
