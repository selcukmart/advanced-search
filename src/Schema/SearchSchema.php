<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Tenant\TenantScope;

/**
 * A built, immutable schema. Everything is validated by the time one exists:
 * types are known, options are resolved, every needed join is declared and the
 * join graph has no cycles.
 */
final class SearchSchema
{
    /**
     * @param array<string, SearchField> $fields
     */
    public function __construct(
        public readonly string $id,
        public readonly string $table,
        public readonly string $alias,
        public readonly string $identifier,
        private readonly array $fields,
        private readonly JoinGraph $joins,
        /** The schema's own tenant scope; null means the configured rule (ADR 0003). */
        public readonly ?TenantScope $tenantScope = null,
    ) {
    }

    /** @return array<string, SearchField> */
    public function fields(): array
    {
        return $this->fields;
    }

    public function has(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    public function field(string $name): SearchField
    {
        return $this->fields[$name] ?? throw InvalidSchemaException::unknownField($this->id, $name);
    }

    public function joins(): JoinGraph
    {
        return $this->joins;
    }

    /**
     * Fields reachable through a declared query parameter, keyed by that
     * parameter. Deep links read these and nothing else.
     *
     * @return array<string, SearchField>
     */
    public function queryParamFields(): array
    {
        $bound = [];

        foreach ($this->fields as $field) {
            $param = $field->queryParam();
            if ($param !== null) {
                $bound[$param] = $field;
            }
        }

        return $bound;
    }

    /** @return array<string, SearchField> */
    public function groupableFields(): array
    {
        return array_filter($this->fields, static fn (SearchField $f): bool => $f->isGroupable());
    }

    /** @return array<string, SearchField> */
    public function orderableFields(): array
    {
        return array_filter($this->fields, static fn (SearchField $f): bool => $f->isOrderable());
    }
}
