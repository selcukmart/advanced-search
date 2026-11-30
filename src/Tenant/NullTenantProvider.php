<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tenant;

/**
 * Default provider for single-tenant applications.
 */
final class NullTenantProvider implements TenantProviderInterface
{
    public function getTenantId(): int|string|null
    {
        return null;
    }
}
