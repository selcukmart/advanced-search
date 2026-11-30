<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Type\SearchTypeInterface;

/**
 * One searchable field, with everything the query and view layers need.
 *
 * A field carries its own SELECT, JOIN and predicate contribution. That is the
 * semantic-layer idea behind Looker explores and Cube views, applied to the
 * filter axis instead of the select axis: the fixed part of an admin listing
 * is its column set, the variable part is which filter the operator reached
 * for, so pruning follows the filter.
 */
final class SearchField
{
    /**
     * @param array<string, mixed> $options resolved by the type's OptionsResolver
     */
    public function __construct(
        public readonly string $name,
        public readonly SearchTypeInterface $type,
        public readonly array $options,
    ) {
    }

    public function label(): string
    {
        return $this->options['label'] ?? $this->name;
    }

    public function column(): string
    {
        return $this->options['column'];
    }

    /** @return list<string> */
    public function needsJoin(): array
    {
        return array_values($this->options['needsJoin']);
    }

    public function select(): ?string
    {
        return $this->options['select'];
    }

    public function predicate(): Predicate
    {
        return $this->options['predicate'] ?? $this->type->getDefaultPredicate();
    }

    public function isOrderable(): bool
    {
        return $this->options['orderable'];
    }

    public function isGroupable(): bool
    {
        return $this->options['groupable'];
    }

    public function groupLabel(): string
    {
        return $this->options['groupLabel'] ?? $this->label();
    }

    /** Explicit direction for the first click, or null to fall back to the type's category. */
    public function firstDirection(): ?string
    {
        return $this->options['first_direction'];
    }

    public function sortCategory(): string
    {
        return $this->type->getSortCategory();
    }

    /** Field contributes to SELECT and JOIN but never to WHERE. */
    public function isFilterable(): bool
    {
        return !$this->options['dont_use_in_sql'];
    }

    public function queryParam(): ?string
    {
        return $this->options['query_param'];
    }

    public function isAlwaysVisible(): bool
    {
        return $this->options['always_visible'];
    }

    public function blockPrefix(): string
    {
        return $this->type->getBlockPrefix();
    }

    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name] ?? $default;
    }
}
