<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Schema\JoinDefinition;
use MartCode\AdvancedSearch\Schema\SearchSchema;

/**
 * Decides which joins the query gets.
 *
 * All three axes are resolved together — filtered, sorted and grouped fields —
 * because a sorted column living behind a join that nobody pulled in makes the
 * query fail, and because resolving them separately lets the two answers
 * disagree. The engine being replaced resolved grouping in a parallel pass
 * that rewrote the finished query.
 */
final class JoinResolver
{
    /**
     * @return list<JoinDefinition> dependencies first, each join once
     */
    public function resolve(SearchSchema $schema, Criteria $criteria): array
    {
        $needed = [];

        foreach ($criteria->touchedFields() as $name) {
            if (!$schema->has($name)) {
                continue;
            }

            foreach ($schema->field($name)->needsJoin() as $join) {
                $needed[$join] = true;
            }
        }

        return $schema->joins()->resolve(array_keys($needed));
    }

    /**
     * True when the resolved set multiplies base rows.
     *
     * @param list<JoinDefinition> $joins
     */
    public function fansOut(array $joins): bool
    {
        foreach ($joins as $join) {
            if ($join->cardinality->fansOut()) {
                return true;
            }
        }

        return false;
    }
}
