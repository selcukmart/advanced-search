<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tenant;

/**
 * Supplies the current tenant so queries and stored criteria stay isolated.
 *
 * The bundle never reaches into the host application for this. An application
 * with no multi-tenancy keeps {@see NullTenantProvider}; one that has it ships
 * its own implementation and the bundle stays unaware of the class behind it.
 */
interface TenantProviderInterface
{
    /**
     * Identifier of the tenant owning the current request, or null when the
     * application is single-tenant.
     *
     * Returning null while `tenant.enabled` is true is a configuration error,
     * not a silent "no filter" — the query layer raises instead of leaking
     * another tenant's rows.
     */
    public function getTenantId(): int|string|null;
}
