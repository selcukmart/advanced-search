<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * A schema declared TenantScope::exclusiveTo() one tenant and the current tenant is another (ADR 0003).
 *
 * The only safe answer is to refuse: an exclusive scope adds no row predicate, so running it for another tenant would
 * show that tenant the exclusive list.
 */
final class TenantScopeDeniedException extends \RuntimeException implements SearchException
{
    public static function forQuery(string $schema): self
    {
        return new self(sprintf(
            'Schema "%s" is exclusive to one tenant and the current tenant is another. Refusing to run the query.',
            $schema
        ));
    }
}
