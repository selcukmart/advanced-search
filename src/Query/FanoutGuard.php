<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use MartCode\AdvancedSearch\Exception\FanoutException;
use MartCode\AdvancedSearch\Schema\SearchSchema;

/**
 * Keeps a one-to-many join from quietly inflating numbers.
 *
 * A listing survives fan-out because grouping by the base identifier collapses
 * the duplicates. An aggregate does not: a SUM over a fanned-out join returns
 * a larger number than the truth and nothing about the result says so. Looker
 * solves this with symmetric aggregates; this is the guard rail version —
 * smaller, and loud where it cannot be correct.
 */
final class FanoutGuard
{
    public const THROW = 'throw';
    public const DISTINCT = 'distinct';
    public const IGNORE = 'ignore';

    public function __construct(private readonly string $onAggregate = self::THROW)
    {
    }

    /**
     * @return string|null the GROUP BY expression a listing needs, or null
     */
    public function listGrouping(SearchSchema $schema, bool $fansOut): ?string
    {
        return $fansOut ? $schema->alias . '.' . $schema->identifier : null;
    }

    /**
     * The COUNT expression for the row count beneath a listing.
     *
     * With fan-out this has to be COUNT(DISTINCT base.id) or the count and the
     * listing disagree — the listing groups the duplicates away, the count
     * does not, and the last page turns up empty.
     */
    public function countExpression(SearchSchema $schema, bool $fansOut): string
    {
        return $fansOut
            ? sprintf('COUNT(DISTINCT %s.%s)', $schema->alias, $schema->identifier)
            : 'COUNT(*)';
    }

    /**
     * @throws FanoutException when configured to refuse an unsafe aggregate
     */
    public function guardAggregate(SearchSchema $schema, bool $fansOut): void
    {
        if (!$fansOut || $this->onAggregate !== self::THROW) {
            return;
        }

        throw FanoutException::unsafeAggregate($schema->id);
    }

    public function aggregateNeedsDistinct(bool $fansOut): bool
    {
        return $fansOut && $this->onAggregate === self::DISTINCT;
    }
}
