<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * Sorting is part of the criteria, not a separate concern: the sorted column
 * may live behind a join, and a join nobody pulled in makes the query fail.
 */
final class Sorting
{
    public const ASC = 'asc';
    public const DESC = 'desc';

    public function __construct(
        public readonly string $field,
        public readonly string $direction = self::ASC,
    ) {
    }

    public function isAscending(): bool
    {
        return $this->direction === self::ASC;
    }

    /** The direction a second click on the same header should produce. */
    public function flipped(): self
    {
        return new self($this->field, $this->isAscending() ? self::DESC : self::ASC);
    }

    public static function normalizeDirection(?string $direction, string $fallback = self::ASC): string
    {
        $direction = strtolower((string)$direction);

        return \in_array($direction, [self::ASC, self::DESC], true) ? $direction : $fallback;
    }
}
