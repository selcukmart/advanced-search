<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use Doctrine\DBAL\Query\QueryBuilder;
use MartCode\AdvancedSearch\Criteria\Filter;
use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Criteria\RangeValue;
use MartCode\AdvancedSearch\Criteria\Wildcard;
use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Query\Text\Folding;
use MartCode\AdvancedSearch\Query\Text\PhoneNormalizer;
use MartCode\AdvancedSearch\Schema\SearchField;
use MartCode\AdvancedSearch\Schema\Storage;
use Psr\Container\ContainerInterface;

/**
 * Turns one filter into one SQL condition.
 *
 * Two rules hold without exception. Every value is a bound parameter — the old
 * engine's protection was addslashes, and column and table names had none at
 * all. And every column reference comes from the schema, so no part of the
 * query is chosen by whoever submitted the form.
 */
final class PredicateCompiler
{
    public function __construct(
        private readonly ?ContainerInterface $customPredicates = null,
        private readonly string $defaultTextStrategy = 'like',
        private readonly string $folding = 'tr',
    ) {
    }

    public function compile(QueryBuilder $qb, SearchField $field, Filter $filter, ParameterNamer $namer): string
    {
        $custom = $field->option('custom_predicate');
        if (\is_string($custom) && $custom !== '') {
            return $this->compileCustom($custom, $qb, $field, $filter, $namer);
        }

        $column = $field->column();

        return match ($filter->predicate) {
            Predicate::EQUALS => $this->binary($qb, $column, '=', $filter->value, $namer),
            Predicate::NOT_EQUALS => $this->binary($qb, $column, '<>', $filter->value, $namer),
            Predicate::GREATER_OR_EQUAL => $this->binary($qb, $column, '>=', $filter->value, $namer),
            Predicate::LESS_OR_EQUAL => $this->binary($qb, $column, '<=', $filter->value, $namer),
            Predicate::IN => $this->inList($qb, $column, $filter->list(), $namer, false),
            Predicate::NOT_IN => $this->inList($qb, $column, $filter->list(), $namer, true),
            Predicate::BETWEEN => $this->range($qb, $field, $filter->range(), $namer),
            Predicate::CONTAINS,
            Predicate::STARTS_WITH,
            Predicate::ENDS_WITH => $this->pattern($qb, $field, $filter, $namer),
        };
    }

    private function compileCustom(
        string $serviceId,
        QueryBuilder $qb,
        SearchField $field,
        Filter $filter,
        ParameterNamer $namer,
    ): string {
        if ($this->customPredicates === null || !$this->customPredicates->has($serviceId)) {
            throw new InvalidSchemaException(sprintf(
                'Field "%s" names custom predicate "%s", which is not a registered service. '
                . 'Tag it martcode_advanced_search.predicate.',
                $field->name,
                $serviceId
            ));
        }

        $predicate = $this->customPredicates->get($serviceId);
        \assert($predicate instanceof CustomPredicateInterface);

        return $predicate->compile($qb, $field, $filter, $namer);
    }

    private function binary(QueryBuilder $qb, string $column, string $operator, mixed $value, ParameterNamer $namer): string
    {
        $name = $namer->next();
        $qb->setParameter($name, $value);

        return sprintf('%s %s :%s', $column, $operator, $name);
    }

    /**
     * @param list<scalar> $values
     */
    private function inList(QueryBuilder $qb, string $column, array $values, ParameterNamer $namer, bool $negate): string
    {
        $placeholders = [];

        foreach ($values as $value) {
            $name = $namer->next();
            $qb->setParameter($name, $value);
            $placeholders[] = ':' . $name;
        }

        if ($placeholders === []) {
            // An empty IN is not valid SQL, and guessing what the operator
            // meant is worse than answering nothing.
            return $negate ? '1 = 1' : '1 = 0';
        }

        return sprintf('%s %sIN (%s)', $column, $negate ? 'NOT ' : '', implode(', ', $placeholders));
    }

    private function range(QueryBuilder $qb, SearchField $field, RangeValue $range, ParameterNamer $namer): string
    {
        $column = $field->column();
        $conditions = [];

        if ($range->from !== null) {
            $conditions[] = $this->binary($qb, $column, '>=', $this->storageValue($field, $range->from), $namer);
        }

        if ($range->to !== null) {
            $conditions[] = $this->binary($qb, $column, '<=', $this->storageValue($field, $range->to), $namer);
        }

        return $conditions === [] ? '1 = 1' : implode(' AND ', $conditions);
    }

    /**
     * Criteria hold dates as dates; the column decides how it wants them.
     * Doing the conversion here rather than in the criteria is what lets a
     * saved search survive a column changing how it stores time.
     */
    private function storageValue(SearchField $field, mixed $value): mixed
    {
        if (!$value instanceof \DateTimeInterface) {
            return $value;
        }

        return $field->option('storage') === Storage::UNIX
            ? $value->getTimestamp()
            : $value->format('Y-m-d H:i:s');
    }

    private function pattern(QueryBuilder $qb, SearchField $field, Filter $filter, ParameterNamer $namer): string
    {
        $value = (string)$filter->value;
        $strategy = $field->option('strategy') ?? $this->defaultTextStrategy;

        if ($strategy === 'phone') {
            return $this->phone($qb, $field->column(), $value, $namer);
        }

        $terms = $strategy === 'like' && $this->folding === 'tr'
            ? Folding::variants($value)
            : [$value];

        $conditions = [];
        foreach ($terms as $term) {
            $name = $namer->next();
            $qb->setParameter($name, $this->wrap($filter->predicate, $term));
            $conditions[] = sprintf("%s LIKE :%s ESCAPE '%s'", $field->column(), $name, Wildcard::ESCAPE_CHARACTER);
        }

        return \count($conditions) === 1 ? $conditions[0] : '(' . implode(' OR ', $conditions) . ')';
    }

    private function wrap(Predicate $predicate, string $term): string
    {
        return match ($predicate) {
            Predicate::STARTS_WITH => Wildcard::startsWith($term),
            Predicate::ENDS_WITH => Wildcard::endsWith($term),
            default => Wildcard::contains($term),
        };
    }

    /**
     * Matching on the trailing significant digits, because the same number is
     * stored a dozen ways across a decade of data entry.
     */
    private function phone(QueryBuilder $qb, string $column, string $value, ParameterNamer $namer): string
    {
        $digits = PhoneNormalizer::significant($value);

        if ($digits === '') {
            return '1 = 0';
        }

        $name = $namer->next();
        $qb->setParameter($name, Wildcard::endsWith($digits));

        return sprintf("%s LIKE :%s ESCAPE '%s'", $column, $name, Wildcard::ESCAPE_CHARACTER);
    }
}
