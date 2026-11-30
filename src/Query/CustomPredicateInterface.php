<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use Doctrine\DBAL\Query\QueryBuilder;
use MartCode\AdvancedSearch\Criteria\Filter;
use MartCode\AdvancedSearch\Schema\SearchField;

/**
 * A comparison the built-in predicates cannot express.
 *
 * Referenced from a schema by service id and resolved through a container, so
 * the target is chosen by the declaration and never by input. The engine being
 * replaced took a base64 segment out of an input NAME, decoded it and called
 * it — on one branch without even checking is_callable first.
 */
interface CustomPredicateInterface
{
    /**
     * @return string a SQL condition; bind every value as a parameter
     */
    public function compile(QueryBuilder $qb, SearchField $field, Filter $filter, ParameterNamer $namer): string;
}
