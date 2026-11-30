<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tenant;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;

/**
 * A schema's own tenant scope (ADR 0003), for lists the configured rule does not fit, such as a list of the tenant
 * table itself.
 *
 * Without one, a schema gets the configured rule: the tenant column on the base table and, unless switched off, on
 * every join. With one, the declared rule applies even when global isolation is off, and joins follow the base row
 * (JoinScope).
 */
final class TenantScope
{
    private const COLUMN = 'column';
    private const EXCLUSIVE = 'exclusive';

    private function __construct(
        private readonly string $kind,
        public readonly ?string $column = null,
        public readonly int|string|null $tenantId = null,
    ) {
    }

    /**
     * base.<column> = :tenant instead of the configured column, for example a dealer's customer list on dealer_id.
     */
    public static function column(string $column): self
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw InvalidSchemaException::invalidScopeColumn($column);
        }

        return new self(self::COLUMN, column: $column);
    }

    /**
     * The schema runs only for this tenant and adds no row predicate, for example the root company's full list. Any
     * other tenant is refused.
     */
    public static function exclusiveTo(int|string $tenantId): self
    {
        return new self(self::EXCLUSIVE, tenantId: $tenantId);
    }

    public function isExclusive(): bool
    {
        return $this->kind === self::EXCLUSIVE;
    }
}
