<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * The grouping axes, if any.
 *
 * Grouping is a mode of the same pipeline, not a parallel system. The engine
 * being replaced kept a separate session bucket, injected its own GROUP BY and
 * rewrote the finished query; the join resolution ran twice and could disagree
 * with itself.
 */
final class Grouping
{
    /** @var list<string> */
    public readonly array $fields;

    /**
     * @param list<string> $fields
     */
    public function __construct(array $fields = [])
    {
        $this->fields = array_values(array_unique($fields));
    }

    public function isActive(): bool
    {
        return $this->fields !== [];
    }
}
