<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * Tenant isolation is on, but the provider could not name the tenant of the
 * current request.
 *
 * The only safe answer is to refuse: running the query without the tenant
 * predicate would return every tenant's rows, and keying search state without
 * the tenant would let one tenant's token open another's criteria.
 */
final class TenantNotResolvedException extends \RuntimeException implements SearchException
{
    public static function forQuery(string $schema): self
    {
        return new self(sprintf(
            'Schema "%s": tenant isolation is enabled but the tenant provider returned null. '
            . 'Refusing to run the query without the tenant predicate.',
            $schema
        ));
    }

    public static function forState(): self
    {
        return new self(
            'Tenant isolation is enabled but the tenant provider returned null. '
            . 'Refusing to read or write search state without the tenant in the key.'
        );
    }
}
