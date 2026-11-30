<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Tenant\JoinScope;

/**
 * One join, declared once.
 *
 * In the engine being replaced every field repeated its whole join chain as a
 * SQL string, and deduplication compared those strings after normalising
 * whitespace. One stray space meant the join went in twice and the row count
 * silently multiplied. Here the identity is the name.
 */
final class JoinDefinition
{
    public function __construct(
        public readonly string $name,
        public readonly string $table,
        public readonly string $alias,
        public readonly string $condition,
        public readonly Cardinality $cardinality,
        public readonly ?string $dependsOn = null,
        public readonly JoinKind $kind = JoinKind::LEFT,
        /** Only read under a schema's declared TenantScope; null there means JoinScope::followsBase() (ADR 0003). */
        public readonly ?JoinScope $scope = null,
    ) {
    }
}
