<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * One field, one comparison, one value. Never SQL.
 *
 * Storing criteria rather than generated SQL is what makes a saved search
 * portable and reviewable, and it means "recover the filter from the SQL" is
 * never a problem anyone has to solve.
 */
final class Filter
{
    /**
     * @param scalar|list<scalar>|RangeValue $value
     */
    public function __construct(
        public readonly string $field,
        public readonly Predicate $predicate,
        public readonly mixed $value,
    ) {
    }

    public function range(): RangeValue
    {
        \assert($this->value instanceof RangeValue);

        return $this->value;
    }

    /** @return list<scalar> */
    public function list(): array
    {
        return \is_array($this->value) ? array_values($this->value) : [$this->value];
    }

    public function scalar(): string|int|float|bool
    {
        \assert(is_scalar($this->value));

        return $this->value;
    }
}
