<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * The comparison a field performs.
 *
 * Deliberately a short list. Ransack ships around twenty matchers; the engine
 * being replaced had four and twelve years of screens never wanted more. Each
 * entry here is one the compiler actually implements — an enum case with no
 * strategy behind it would be the silent-skip failure all over again.
 */
enum Predicate: string
{
    case EQUALS = 'eq';
    case NOT_EQUALS = 'neq';
    case CONTAINS = 'contains';
    case STARTS_WITH = 'starts';
    case ENDS_WITH = 'ends';
    case IN = 'in';
    case NOT_IN = 'not_in';
    case BETWEEN = 'between';
    case GREATER_OR_EQUAL = 'gte';
    case LESS_OR_EQUAL = 'lte';

    /** Does this predicate read a pair of bounds rather than a single value? */
    public function isRange(): bool
    {
        return $this === self::BETWEEN;
    }

    /** Does this predicate read a list rather than a single value? */
    public function isList(): bool
    {
        return $this === self::IN || $this === self::NOT_IN;
    }

    /** Does this predicate run a pattern match, and therefore need wildcard escaping? */
    public function isPattern(): bool
    {
        return $this === self::CONTAINS || $this === self::STARTS_WITH || $this === self::ENDS_WITH;
    }
}
