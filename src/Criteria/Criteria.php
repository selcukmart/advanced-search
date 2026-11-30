<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * What the operator asked for. Immutable, storable, free of SQL.
 *
 * This is the object a saved search persists as JSON. Keeping it storage
 * agnostic is deliberate: a date lives here as a date, not as the unix integer
 * some column happens to want, so changing how a column stores its dates does
 * not invalidate every saved search.
 */
final class Criteria
{
    /**
     * @param array<string, Filter>  $filters
     * @param array<string, string>  $rejected field => why its input was not usable
     */
    public function __construct(
        private readonly array $filters = [],
        public readonly ?Sorting $sorting = null,
        public readonly Grouping $grouping = new Grouping(),
        private readonly array $rejected = [],
    ) {
    }

    /** @return array<string, Filter> */
    public function filters(): array
    {
        return $this->filters;
    }

    public function has(string $field): bool
    {
        return isset($this->filters[$field]);
    }

    public function filter(string $field): ?Filter
    {
        return $this->filters[$field] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->filters === [] && $this->sorting === null && !$this->grouping->isActive();
    }

    /**
     * Input the factory could not use — a date that would not parse, a number
     * that was not one.
     *
     * Kept rather than dropped so the view can say so. Silently ignoring bad
     * input leaves the operator looking at unfiltered results wondering why,
     * which is the same class of failure as a field that never renders.
     *
     * @return array<string, string>
     */
    public function rejected(): array
    {
        return $this->rejected;
    }

    /**
     * Every field the query will have to reach: filtered, sorted or grouped.
     *
     * This list is the input to join pruning. Note the axis — it is the fields
     * the operator *searched in*, not the columns the screen displays. BI
     * tools prune by the select axis because their result grid is variable;
     * an admin listing has a fixed column set and sixty filters, so the useful
     * axis is this one.
     *
     * @return list<string>
     */
    public function touchedFields(): array
    {
        $fields = array_keys($this->filters);

        if ($this->sorting !== null) {
            $fields[] = $this->sorting->field;
        }

        foreach ($this->grouping->fields as $field) {
            $fields[] = $field;
        }

        return array_values(array_unique($fields));
    }

    public function withSorting(?Sorting $sorting): self
    {
        return new self($this->filters, $sorting, $this->grouping, $this->rejected);
    }

    public function withGrouping(Grouping $grouping): self
    {
        return new self($this->filters, $this->sorting, $grouping, $this->rejected);
    }

    public function withoutFilter(string $field): self
    {
        $filters = $this->filters;
        unset($filters[$field]);

        return new self($filters, $this->sorting, $this->grouping, $this->rejected);
    }
}
