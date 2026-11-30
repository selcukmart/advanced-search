<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\View;

use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Criteria\RangeValue;
use MartCode\AdvancedSearch\Criteria\Sorting;
use MartCode\AdvancedSearch\Schema\SearchField;
use MartCode\AdvancedSearch\Http\CsrfWriteGuard;
use MartCode\AdvancedSearch\Http\WriteGuardInterface;
use MartCode\AdvancedSearch\SavedSearch\SavedSearch;
use MartCode\AdvancedSearch\SavedSearch\SavedSearchStoreInterface;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\State\ViewerProviderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Turns a schema and the criteria behind it into something a theme can render.
 *
 * Three behaviours here are easy to leave out of a rewrite and each one is
 * noticed the day it goes missing: the boxes keep what was searched for, a
 * hidden field that carries a value opens itself, and a sort link carries the
 * rest of the query string along.
 */
final class ViewFactory
{
    public function __construct(
        private readonly int $initiallyVisible = 4,
        private readonly string $tokenParam = 'search_query',
        private readonly string $prefix = 'mas',
        private readonly ?SavedSearchStoreInterface $saved = null,
        private readonly ?ViewerProviderInterface $viewer = null,
        private readonly ?UrlGeneratorInterface $router = null,
        private readonly ?WriteGuardInterface $guard = null,
    ) {
    }

    /**
     * @return array{name: string, value: string}|null
     */
    private function csrfField(Request $request): ?array
    {
        if ($this->saveUrl($request) === '') {
            // The routes were never imported, so nothing can be posted and
            // there is nothing to protect. Minting a token anyway would force
            // a session onto every page that merely renders a filter panel.
            return null;
        }

        if (!$this->guard instanceof CsrfWriteGuard) {
            // Another mechanism, or none. The application that replaced the
            // guard puts its own field in through search_extra_fields.
            return null;
        }

        return ['name' => $this->guard->fieldName(), 'value' => $this->guard->token()];
    }

    /**
     * Where "keep" posts, or nothing when the routes were never imported.
     */
    private function saveUrl(Request $request): string
    {
        if ($this->router === null) {
            return '';
        }

        try {
            return $this->router->generate('martcode_advanced_search_save');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * What is kept for this screen, or nothing when saved searches are off.
     *
     * A store that fails is not allowed to take the screen down with it: the
     * menus go empty and the operator can still search, which is a far better
     * failure than a filter panel that will not render.
     *
     * @return list<SavedSearch>
     */
    private function keptSearches(SearchSchema $schema, string $scope, string $type): array
    {
        if ($this->saved === null) {
            return [];
        }

        try {
            return $this->saved->listFor($schema->id, $scope, $type, $this->viewer?->currentViewer());
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Identifies THIS SCREEN for per-browser preferences, such as which fields
     * the operator keeps open.
     *
     * The route name, because a screen is what the operator is choosing for -
     * and one schema can legitimately be rendered on two routes, which would
     * then share a preference they never asked to share.
     *
     * Falls back to the schema id outside routing (a sub-request, a test, a
     * console render). Renaming a route loses the stored preferences and the
     * panel returns to its declared defaults; that is a soft landing, not a
     * failure, and it is the reason this never holds anything but preferences.
     */
    private function scope(SearchSchema $schema, Request $request): string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) && $route !== '' ? $route : $schema->id;
    }

    public function create(SearchSchema $schema, Criteria $criteria, Request $request, string $token = ''): SearchView
    {
        $fields = [];
        $position = 0;

        foreach ($schema->fields() as $field) {
            $fields[] = $this->field($schema, $field, $criteria, $request, $position++);
        }

        $scope = $this->scope($schema, $request);

        $groupable = array_values(array_filter(
            $fields,
            static fn (SearchFieldView $v): bool => $v->option('groupable') === true
        ));

        return new SearchView(
            schemaId: $schema->id,
            prefix: $this->prefix,
            scope: $scope,
            action: $request->getPathInfo(),
            fields: $fields,
            // The panel opens by itself when a search is in effect. Collapsed
            // filters over filtered results is a confusing place to land.
            active: !$criteria->isEmpty(),
            resetUrl: $request->getPathInfo(),
            rejected: $criteria->rejected(),
            groupable: $groupable,
            grouping: $criteria->grouping->fields,
            hidden: $this->carriedParameters($request),
            savedSearches: $this->keptSearches($schema, $scope, SavedSearch::SEARCH),
            savedGroupings: $this->keptSearches($schema, $scope, SavedSearch::GROUPING),
            tokenParam: $this->tokenParam,
            token: $token,
            /*
             * Empty unless the application imported the bundle's routes. The
             * theme hides copy and keep when it is, because a button that
             * cannot do anything teaches operators to ignore the row it sits
             * in - and the endpoint refuses by default anyway.
             */
            saveUrl: $this->saveUrl($request),
            csrf: $this->csrfField($request),
        );
    }

    private function field(
        SearchSchema $schema,
        SearchField $field,
        Criteria $criteria,
        Request $request,
        int $position,
    ): SearchFieldView {
        $filter = $criteria->filter($field->name);
        $value = $filter === null ? null : $this->displayValue($field, $filter->value);
        $rejected = $criteria->rejected()[$field->name] ?? null;

        /*
         * A field the operator searched in must be on screen even if it sits
         * past the fold, or they cannot see - let alone correct - the filter
         * that is shaping the results. Same for one whose input was rejected.
         */
        $visible = $position < $this->initiallyVisible
            || $value !== null
            || $rejected !== null
            || $field->isAlwaysVisible();

        $sorted = $criteria->sorting !== null && $criteria->sorting->field === $field->name;

        return new SearchFieldView(
            name: $field->name,
            label: $field->label(),
            prefix: $this->prefix,
            blockPrefix: $field->blockPrefix(),
            inputName: CriteriaFactory::FILTER_PARAM . '[' . $field->name . ']',
            value: $value,
            choices: $this->choices($field),
            dependsOn: $this->dependsOn($field),
            choiceParents: $this->choiceParents($field),
            visible: $visible,
            help: $field->option('help'),
            rejected: $rejected,
            orderable: $field->isOrderable(),
            sortUrl: $field->isOrderable() ? $this->sortUrl($request, $field, $criteria) : null,
            sortDirection: $sorted ? $criteria->sorting->direction : null,
            sorted: $sorted,
            options: $field->options,
        );
    }

    /**
     * Values as the form wants them back: a date returns in the format its
     * own field parses, not in whatever the column stores.
     */
    private function displayValue(SearchField $field, mixed $value): mixed
    {
        if (!$value instanceof RangeValue) {
            return $value;
        }

        $format = (string)$field->option('input_format', 'd.m.Y');

        return [
            'from' => $this->bound($value->from, $format),
            'to' => $this->bound($value->to, $format),
        ];
    }

    private function bound(mixed $bound, string $format): mixed
    {
        return $bound instanceof \DateTimeInterface ? $bound->format($format) : $bound;
    }

    /**
     * @return array<int|string, string>
     */
    private function choices(SearchField $field): array
    {
        $choices = $field->option('choices', []);

        return \is_callable($choices) ? $choices() : (array)$choices;
    }

    /**
     * Which parent each choice belongs to. Resolved here, like the choices
     * themselves, so a theme never has to know that either can be a callable.
     *
     * @return array<array-key, scalar>
     */
    private function choiceParents(SearchField $field): array
    {
        $parents = $field->option('choice_parents', []);
        $parents = \is_callable($parents) ? $parents() : (array)$parents;
        $dependsOn = $this->dependsOn($field);

        if ($dependsOn === []) {
            return [];
        }

        /*
         * Normalised here so a theme never has to ask which shape it got: a
         * schema with one dependency writes `value => parent`, one with
         * several writes `value => [field => parent]`, and both arrive as the
         * second.
         */
        $normalised = [];
        foreach ($parents as $value => $parent) {
            $normalised[$value] = \is_array($parent) ? $parent : [$dependsOn[0] => $parent];
        }

        return $normalised;
    }

    /**
     * @return list<string>
     */
    private function dependsOn(SearchField $field): array
    {
        $dependsOn = $field->option('depends_on');

        if ($dependsOn === null || $dependsOn === '') {
            return [];
        }

        return array_values(array_filter((array)$dependsOn, static fn ($n): bool => \is_string($n) && $n !== ''));
    }

    /**
     * The sort link carries the rest of the query string, `search_query`
     * included. Without that, clicking a column header drops the search the
     * operator just ran.
     */
    private function sortUrl(Request $request, SearchField $field, Criteria $criteria): string
    {
        $params = $request->query->all();

        $params[CriteriaFactory::SORT_PARAM] = $field->name;
        $params[CriteriaFactory::DIRECTION_PARAM] = $this->nextDirection($field, $criteria);

        return $request->getPathInfo() . '?' . http_build_query($params);
    }

    /**
     * Clicking the column you are already sorted by flips it. Clicking a new
     * one starts from the direction its type reads naturally: text forwards,
     * dates and numbers backwards.
     */
    private function nextDirection(SearchField $field, Criteria $criteria): string
    {
        if ($criteria->sorting !== null && $criteria->sorting->field === $field->name) {
            return $criteria->sorting->flipped()->direction;
        }

        return $field->firstDirection()
            ?? (\in_array($field->sortCategory(), ['date', 'number'], true) ? Sorting::DESC : Sorting::ASC);
    }

    /**
     * Query parameters the form has to carry through so a POST does not lose
     * the page's own context (?tip=1, ?job=7).
     *
     * @return array<string, string>
     */
    private function carriedParameters(Request $request): array
    {
        $skip = [
            CriteriaFactory::FILTER_PARAM,
            CriteriaFactory::GROUP_PARAM,
            CriteriaFactory::SORT_PARAM,
            CriteriaFactory::DIRECTION_PARAM,
            $this->tokenParam,
        ];

        $carried = [];
        foreach ($request->query->all() as $key => $value) {
            if (!\in_array($key, $skip, true) && is_scalar($value)) {
                $carried[$key] = (string)$value;
            }
        }

        return $carried;
    }
}
