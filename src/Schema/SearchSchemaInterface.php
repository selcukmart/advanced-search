<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

/**
 * A screen's declaration of what can be searched.
 *
 * Implementations are services, so a schema may inject whatever it needs to
 * build its choice lists — repositories, the current user, a tenant.
 */
interface SearchSchemaInterface
{
    public function build(SearchSchemaBuilder $builder): void;
}
