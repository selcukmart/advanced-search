<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

use MartCode\AdvancedSearch\Exception\InvalidValueException;
use MartCode\AdvancedSearch\Schema\SearchField;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use Symfony\Component\HttpFoundation\Request;

/**
 * The only place submitted input becomes criteria.
 *
 * Input arrives under short opaque names:
 *
 *     s[name]  s[created][from]  s[created][to]  g[]=status  sort=name  dir=desc
 *
 * The engine being replaced made the name itself the protocol — a base64
 * segment, a numbered range marker, a trailing N for numeric — and every
 * fragile behaviour it had grew out of parsing those names back. Here the name
 * is a key into the schema and carries no meaning of its own, so there is no
 * name to decode.
 */
final class CriteriaFactory
{
    public const FILTER_PARAM = 's';
    public const GROUP_PARAM = 'g';
    public const SORT_PARAM = 'sort';
    public const DIRECTION_PARAM = 'dir';

    public function fromRequest(SearchSchema $schema, Request $request): Criteria
    {
        $input = $request->isMethod('POST')
            ? (array)$request->request->all(self::FILTER_PARAM)
            : (array)$request->query->all(self::FILTER_PARAM);

        // Deep links: ?durum=1. Only parameters a field declared through
        // bindQueryParam are read; every other query key is ignored. The old
        // engine turned a `__` in any GET key into a `.` and fed it to the
        // WHERE clause, so a column name could arrive from the client.
        foreach ($schema->queryParamFields() as $param => $field) {
            if (!\array_key_exists($field->name, $input) && $request->query->has($param)) {
                $input[$field->name] = $request->query->all()[$param];
            }
        }

        [$filters, $rejected] = $this->buildFilters($schema, $input);

        return new Criteria(
            $filters,
            $this->buildSorting($schema, $request),
            $this->buildGrouping($schema, $request),
            $rejected,
        );
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, Filter>, 1: array<string, string>}
     */
    private function buildFilters(SearchSchema $schema, array $input): array
    {
        $filters = [];
        $rejected = [];

        foreach ($input as $name => $raw) {
            if (!\is_string($name) || !$schema->has($name)) {
                continue;   // stale bookmark or hand-edited URL; not an error
            }

            $field = $schema->field($name);

            if (!$field->isFilterable()) {
                continue;   // declared dont_use_in_sql: shown, never filtered
            }

            try {
                $value = $field->type->normalize($raw, $field->options);
            } catch (InvalidValueException $e) {
                $rejected[$name] = $e->getMessage();

                continue;
            }

            if ($value === null) {
                continue;   // left blank. "0" is a value and does not land here.
            }

            $filters[$name] = new Filter($name, $this->predicateFor($field, $value), $value);
        }

        return [$filters, $rejected];
    }

    /**
     * A multi-select declared as an equality quietly becomes an IN. Leaving it
     * as equality would compare a column to a list and fail at the database,
     * far from the declaration that caused it.
     */
    private function predicateFor(SearchField $field, mixed $value): Predicate
    {
        $predicate = $field->predicate();

        if (\is_array($value) && !$predicate->isList() && !$predicate->isRange()) {
            return $predicate === Predicate::NOT_EQUALS ? Predicate::NOT_IN : Predicate::IN;
        }

        return $predicate;
    }

    private function buildSorting(SearchSchema $schema, Request $request): ?Sorting
    {
        $field = $request->query->get(self::SORT_PARAM);

        if (!\is_string($field) || !$schema->has($field) || !$schema->field($field)->isOrderable()) {
            return null;
        }

        return new Sorting($field, Sorting::normalizeDirection(
            $request->query->get(self::DIRECTION_PARAM),
            $this->firstDirection($schema->field($field))
        ));
    }

    /**
     * Direction of the first click. Text reads forwards; a date or a number
     * almost always wants the newest or largest first, and the old engine's
     * blanket "asc" meant every date column opened at its oldest row.
     */
    private function firstDirection(SearchField $field): string
    {
        return $field->firstDirection()
            ?? (\in_array($field->sortCategory(), ['date', 'number'], true) ? Sorting::DESC : Sorting::ASC);
    }

    private function buildGrouping(SearchSchema $schema, Request $request): Grouping
    {
        /*
         * Same POST/GET rule as the filters.
         *
         * Reading grouping from the query string only was a real defect: the
         * panel submits by POST, so every statistics box the operator ticked
         * vanished on the way in and the screen came back with the filters
         * applied and no tallies, silently.
         */
        $requested = $request->isMethod('POST')
            ? (array)$request->request->all(self::GROUP_PARAM)
            : (array)$request->query->all(self::GROUP_PARAM);

        $fields = array_filter(
            $requested,
            static fn ($name): bool => \is_string($name) && $schema->has($name) && $schema->field($name)->isGroupable()
        );

        return new Grouping(array_values($fields));
    }

    /**
     * Re-applies the sorting and grouping axes from the current request to
     * criteria that came from somewhere else.
     *
     * This is what makes a sort link work on a restored search: the filters
     * come from the token, the sort comes from the link that was just
     * clicked. Rebuilding everything from the request would drop the filters;
     * ignoring the request would freeze the sort.
     */
    public function withRequestAxes(SearchSchema $schema, Criteria $criteria, Request $request): Criteria
    {
        $sorting = $this->buildSorting($schema, $request);
        if ($sorting !== null) {
            $criteria = $criteria->withSorting($sorting);
        }

        $grouping = $this->buildGrouping($schema, $request);
        if ($grouping->isActive()) {
            $criteria = $criteria->withGrouping($grouping);
        }

        return $criteria;
    }

    // ------------------------------------------------------------ persistence

    /**
     * A readable JSON document, not an encoded blob.
     *
     * What is stored is the question, never the generated SQL. A saved search
     * stays portable and reviewable, and "recover the filter from the SQL" is
     * a problem nobody has to solve.
     *
     * @return array<string, mixed>
     */
    public function toArray(Criteria $criteria): array
    {
        $filters = [];

        foreach ($criteria->filters() as $filter) {
            $entry = ['field' => $filter->field, 'predicate' => $filter->predicate->value];

            if ($filter->value instanceof RangeValue) {
                $entry['range'] = $this->rangeToArray($filter->value);
            } else {
                $entry['value'] = $filter->value;
            }

            $filters[] = $entry;
        }

        $data = ['filters' => $filters];

        if ($criteria->sorting !== null) {
            $data['sort'] = [
                'field' => $criteria->sorting->field,
                'direction' => $criteria->sorting->direction,
            ];
        }

        if ($criteria->grouping->isActive()) {
            $data['group'] = $criteria->grouping->fields;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function fromArray(SearchSchema $schema, array $data): Criteria
    {
        $filters = [];

        foreach ($data['filters'] ?? [] as $entry) {
            $name = $entry['field'] ?? null;

            // A schema can lose a field between saving and loading. Dropping
            // the filter is right; failing the page is not.
            if (!\is_string($name) || !$schema->has($name)) {
                continue;
            }

            $predicate = Predicate::tryFrom((string)($entry['predicate'] ?? ''));
            if ($predicate === null) {
                continue;
            }

            $value = \array_key_exists('range', $entry)
                ? $this->rangeFromArray((array)$entry['range'])
                : ($entry['value'] ?? null);

            if ($value === null) {
                continue;
            }

            $filters[$name] = new Filter($name, $predicate, $value);
        }

        $sorting = null;
        if (isset($data['sort']['field']) && $schema->has((string)$data['sort']['field'])) {
            $sorting = new Sorting(
                (string)$data['sort']['field'],
                Sorting::normalizeDirection($data['sort']['direction'] ?? null)
            );
        }

        $group = array_filter(
            (array)($data['group'] ?? []),
            static fn ($name): bool => \is_string($name) && $schema->has($name)
        );

        return new Criteria($filters, $sorting, new Grouping(array_values($group)));
    }

    /**
     * @return array<string, mixed>
     */
    private function rangeToArray(RangeValue $range): array
    {
        $kind = $range->from instanceof \DateTimeInterface || $range->to instanceof \DateTimeInterface
            ? 'date'
            : 'number';

        return [
            'kind' => $kind,
            'from' => $this->boundToScalar($range->from),
            'to' => $this->boundToScalar($range->to),
        ];
    }

    private function boundToScalar(mixed $bound): int|float|string|null
    {
        return $bound instanceof \DateTimeInterface ? $bound->format(\DateTimeInterface::ATOM) : $bound;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function rangeFromArray(array $data): ?RangeValue
    {
        $isDate = ($data['kind'] ?? null) === 'date';

        $from = $this->boundFromScalar($data['from'] ?? null, $isDate);
        $to = $this->boundFromScalar($data['to'] ?? null, $isDate);

        $range = new RangeValue($from, $to);

        return $range->isEmpty() ? null : $range;
    }

    private function boundFromScalar(mixed $value, bool $isDate): int|float|string|\DateTimeImmutable|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!$isDate) {
            return $value;
        }

        try {
            return new \DateTimeImmutable((string)$value);
        } catch (\Exception) {
            return null;
        }
    }
}
