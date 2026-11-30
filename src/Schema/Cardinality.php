<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

/**
 * How many rows of the joined table a base row can meet.
 *
 * Declared once per join instead of being rediscovered per query. A
 * ONE_TO_MANY join multiplies base rows, which is harmless for a listing that
 * groups by the base id and quietly wrong for a SUM. The query layer needs to
 * know which it is before it can protect anything.
 */
enum Cardinality: string
{
    case MANY_TO_ONE = 'many_to_one';
    case ONE_TO_MANY = 'one_to_many';

    public function fansOut(): bool
    {
        return $this === self::ONE_TO_MANY;
    }
}
