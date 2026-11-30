<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Type\TypeRegistry;

/**
 * Builds schemas, from a declaration object or from an array.
 *
 * The array door is not a migration path for the old declarations; it exists
 * for schemas whose fields are only known at runtime, such as a screen whose
 * filters come from user-defined metadata.
 */
final class SearchSchemaFactory
{
    public function __construct(private readonly TypeRegistry $types)
    {
    }

    public function create(string $id, SearchSchemaInterface $schema): SearchSchema
    {
        $builder = new SearchSchemaBuilder($id, $this->types);
        $schema->build($builder);

        return $builder->build();
    }

    public function builder(string $id): SearchSchemaBuilder
    {
        return new SearchSchemaBuilder($id, $this->types);
    }

    /**
     * @param array{
     *     table: string,
     *     alias?: string,
     *     joins?: list<array{table: string, alias: string, on: string, cardinality: Cardinality, dependsOn?: string|null, name?: string|null, kind?: JoinKind}>,
     *     fields: array<string, array{type: string, options?: array<string, mixed>}>
     * } $definition
     */
    public function fromArray(string $id, array $definition): SearchSchema
    {
        $builder = $this->builder($id)->from(
            $definition['table'],
            $definition['alias'] ?? 't',
            $definition['identifier'] ?? 'id'
        );

        foreach ($definition['joins'] ?? [] as $join) {
            $builder->join(
                table: $join['table'],
                alias: $join['alias'],
                on: $join['on'],
                cardinality: $join['cardinality'],
                dependsOn: $join['dependsOn'] ?? null,
                name: $join['name'] ?? null,
                kind: $join['kind'] ?? JoinKind::LEFT,
            );
        }

        foreach ($definition['fields'] as $name => $field) {
            $builder->add($name, $field['type'], $field['options'] ?? []);
        }

        return $builder->build();
    }
}
