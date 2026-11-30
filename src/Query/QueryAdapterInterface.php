<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Schema\SearchSchema;

/**
 * Applies criteria to a query builder.
 *
 * An interface because the query builder is not the bundle's decision. DBAL
 * ships; an ORM adapter is the same contract over a different builder.
 *
 * @template T of object
 */
interface QueryAdapterInterface
{
    /**
     * @param T $queryBuilder
     */
    public function apply(object $queryBuilder, SearchSchema $schema, Criteria $criteria, QueryMode $mode): void;
}
