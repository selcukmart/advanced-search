<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\View;

/**
 * The whole panel, ready to render.
 */
final class SearchView
{
    /**
     * @param list<SearchFieldView>  $fields
     * @param array<string, string>  $rejected  field => why its input was unusable
     * @param list<SearchFieldView>  $groupable
     * @param list<string>           $grouping  currently active grouping axes
     * @param array<string, string>  $hidden    query parameters to carry through the form
     */
    public function __construct(
        public readonly string $schemaId,
        /** Every generated CSS class, element id and data attribute starts here. */
        public readonly string $prefix,
        /** Identifies this screen for per-browser preferences; see ViewFactory::scope(). */
        public readonly string $scope,
        public readonly string $action,
        public readonly array $fields,
        public readonly bool $active,
        public readonly string $resetUrl,
        public readonly array $rejected = [],
        public readonly array $groupable = [],
        public readonly array $grouping = [],
        public readonly array $hidden = [],
        /**
         * Kept searches and kept statistics profiles for THIS screen.
         *
         * Two lists rather than one with a flag, because they are two menus in
         * the title bar and merging them would mean the theme doing the
         * splitting on every render.
         *
         * @var list<\MartCode\AdvancedSearch\SavedSearch\SavedSearch>
         */
        public readonly array $savedSearches = [],
        /** @var list<\MartCode\AdvancedSearch\SavedSearch\SavedSearch> */
        public readonly array $savedGroupings = [],
        public readonly string $method = 'POST',
        /** Query key a kept search is opened with; configuration, not a constant. */
        public readonly string $tokenParam = 'search_query',
        /** The token this view is showing, when one restored it. */
        public readonly string $token = '',
        /** Where "keep" posts. Empty means the application wired no endpoint. */
        public readonly string $saveUrl = '',
        /**
         * Forgery token for the write endpoints, as name and value.
         *
         * It rides in the form rather than being fetched by the script,
         * because the script's job is to copy hidden inputs without knowing
         * what any of them mean - which is also what lets an application swap
         * in its own mechanism by overriding one block.
         *
         * @var array{name: string, value: string}|null
         */
        public readonly ?array $csrf = null,
    ) {
    }

    /** @return list<SearchFieldView> */
    public function visibleFields(): array
    {
        return array_values(array_filter($this->fields, static fn (SearchFieldView $f): bool => $f->visible));
    }

    /** @return list<SearchFieldView> */
    public function hiddenFields(): array
    {
        return array_values(array_filter($this->fields, static fn (SearchFieldView $f): bool => !$f->visible));
    }

    public function field(string $name): ?SearchFieldView
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    public function hasRejections(): bool
    {
        return $this->rejected !== [];
    }
}
