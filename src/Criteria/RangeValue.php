<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * A pair of bounds, either of which may be missing.
 *
 * An open bound is a legitimate search — "everything after March" — not an
 * incomplete one. The engine being replaced paired the two halves by counting
 * declarations and submissions, so a half-filled range could land on the wrong
 * field; here the pair is one object from the moment it is read.
 */
final class RangeValue
{
    public function __construct(
        public readonly int|float|string|\DateTimeImmutable|null $from = null,
        public readonly int|float|string|\DateTimeImmutable|null $to = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->from === null && $this->to === null;
    }

    public function isOpenEnded(): bool
    {
        return !$this->isEmpty() && ($this->from === null || $this->to === null);
    }

    /**
     * Bounds the user entered backwards are swapped rather than rejected.
     * Typing the later date first is a slip, not a different question.
     */
    public function ordered(): self
    {
        if ($this->from === null || $this->to === null) {
            return $this;
        }

        return $this->from <= $this->to ? $this : new self($this->to, $this->from);
    }
}
