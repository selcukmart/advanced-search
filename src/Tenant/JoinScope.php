<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tenant;

/**
 * How a join is scoped under a schema's declared TenantScope (ADR 0003). Without a declared schema scope it has no
 * effect: the configured rule applies.
 */
final class JoinScope
{
    private function __construct(public readonly bool $boundByOn)
    {
    }

    /**
     * The default under a declared scope: join.<tenant column> = base.<identifier>, added to the join's ON clause, so
     * a LEFT join keeps base rows that have no match.
     */
    public static function followsBase(): self
    {
        return new self(false);
    }

    /**
     * The ON clause already binds the joined row to the base row by key, such as the self-join p.id = c.ebeveyn_id on
     * a table without a tenant column. Declared, never assumed.
     */
    public static function boundByOn(): self
    {
        return new self(true);
    }
}
