<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;

/**
 * The declared joins and the order they must be applied in.
 *
 * resolve() is the whole point of the bundle: given only the joins the
 * submitted filters, grouping and sorting actually reached for, it returns
 * those plus their dependencies, in an order the database will accept, with
 * nothing else attached.
 */
final class JoinGraph
{
    /** @var array<string, JoinDefinition> */
    private array $joins = [];

    public function add(JoinDefinition $join): void
    {
        if (isset($this->joins[$join->name])) {
            throw InvalidSchemaException::duplicateJoin($join->name);
        }

        $this->joins[$join->name] = $join;
    }

    public function has(string $name): bool
    {
        return isset($this->joins[$name]);
    }

    public function get(string $name): JoinDefinition
    {
        return $this->joins[$name] ?? throw InvalidSchemaException::unknownDependency('(caller)', $name);
    }

    /** @return array<string, JoinDefinition> */
    public function all(): array
    {
        return $this->joins;
    }

    public function isEmpty(): bool
    {
        return $this->joins === [];
    }

    /**
     * Validates that every dependency exists and that no cycle exists.
     * Called once when the schema is built, so a broken graph cannot reach
     * a request.
     */
    public function validate(): void
    {
        foreach ($this->joins as $join) {
            if ($join->dependsOn !== null && !isset($this->joins[$join->dependsOn])) {
                throw InvalidSchemaException::unknownDependency($join->name, $join->dependsOn);
            }
        }

        $resolved = [];
        foreach (array_keys($this->joins) as $name) {
            $this->walk($name, [], $resolved);
        }
    }

    /**
     * The joins needed for the given names, dependencies first, each once.
     *
     * @param iterable<string> $names
     *
     * @return list<JoinDefinition>
     */
    public function resolve(iterable $names): array
    {
        $resolved = [];

        foreach ($names as $name) {
            $this->walk($name, [], $resolved);
        }

        return array_values($resolved);
    }

    /**
     * @param list<string>                    $path     names being visited, for cycle reporting
     * @param array<string, JoinDefinition>   $resolved accumulator, keyed by name so a join lands once
     */
    private function walk(string $name, array $path, array &$resolved): void
    {
        if (isset($resolved[$name])) {
            return;
        }

        if (\in_array($name, $path, true)) {
            $path[] = $name;

            throw InvalidSchemaException::joinCycle($path);
        }

        $join = $this->joins[$name] ?? throw InvalidSchemaException::unknownDependency('(request)', $name);

        if ($join->dependsOn !== null) {
            $path[] = $name;
            $this->walk($join->dependsOn, $path, $resolved);
        }

        $resolved[$name] = $join;
    }
}
