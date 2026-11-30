<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

use Doctrine\DBAL\Query\QueryBuilder;
use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Exception\EmptyGroupingException;
use MartCode\AdvancedSearch\Schema\JoinDefinition;
use MartCode\AdvancedSearch\Schema\JoinKind;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Exception\TenantNotResolvedException;
use MartCode\AdvancedSearch\Exception\TenantScopeDeniedException;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use MartCode\AdvancedSearch\Tenant\TenantScope;

/**
 * Builds the query.
 *
 * The part worth reading is what is absent: a screen declaring sixty filters
 * and receiving one produces a query with one join. The joins are not
 * collected from the columns being displayed — those are fixed — but from the
 * fields the operator actually searched, sorted or grouped by.
 *
 * @implements QueryAdapterInterface<QueryBuilder>
 */
final class DbalQueryAdapter implements QueryAdapterInterface
{
    /** Result-set alias for the nth grouped column: mcas_group_0, _1, ... */
    public const GROUP_ALIAS = 'mcas_group_';

    /** Result-set alias for the tally. */
    public const COUNT_ALIAS = 'mcas_count';

    public function __construct(
        private readonly JoinResolver $joins,
        private readonly PredicateCompiler $predicates,
        private readonly FanoutGuard $fanout,
        private readonly ?TenantProviderInterface $tenants = null,
        private readonly bool $tenantEnabled = false,
        private readonly string $tenantColumn = 'company_id',
        private readonly bool $tenantPropagatesToJoins = true,
    ) {
    }

    public function apply(object $queryBuilder, SearchSchema $schema, Criteria $criteria, QueryMode $mode): void
    {
        \assert($queryBuilder instanceof QueryBuilder);

        $namer = new ParameterNamer();
        $joins = $this->joins->resolve($schema, $criteria);
        $fansOut = $this->joins->fansOut($joins);

        $queryBuilder->from($schema->table, $schema->alias);

        $this->applyJoins($queryBuilder, $schema, $joins);
        $this->applyTenant($queryBuilder, $schema, $joins, $namer);
        $this->applyFilters($queryBuilder, $schema, $criteria, $namer);
        $this->applyProjection($queryBuilder, $schema, $criteria, $mode, $fansOut);
    }

    /**
     * @param list<JoinDefinition> $joins
     */
    private function applyJoins(QueryBuilder $qb, SearchSchema $schema, array $joins): void
    {
        foreach ($joins as $join) {
            $from = $join->dependsOn === null
                ? $schema->alias
                : $schema->joins()->get($join->dependsOn)->alias;
            $condition = $this->joinCondition($schema, $join);

            match ($join->kind) {
                JoinKind::INNER => $qb->innerJoin($from, $join->table, $join->alias, $condition),
                JoinKind::LEFT => $qb->leftJoin($from, $join->table, $join->alias, $condition),
            };
        }
    }

    /**
     * Under a declared scope a join follows the base row in its ON clause, so a LEFT join keeps base rows without a
     * match; a join declared JoinScope::boundByOn() keeps its condition as written (ADR 0003). Without a declared
     * scope the condition is untouched and applyTenant() adds the configured rule.
     */
    private function joinCondition(SearchSchema $schema, JoinDefinition $join): string
    {
        if ($schema->tenantScope === null || $join->scope?->boundByOn === true) {
            return $join->condition;
        }

        return sprintf(
            '(%s) AND %s.%s = %s.%s',
            $join->condition,
            $join->alias,
            $this->tenantColumn,
            $schema->alias,
            $schema->identifier
        );
    }

    /**
     * Tenant isolation on the base table and, unless switched off, on every
     * joined one.
     *
     * In the engine being replaced this predicate was typed by hand into each
     * join declaration, which made it a thing you could forget. Here it is
     * configuration, and forgetting is not available.
     *
     * @param list<JoinDefinition> $joins
     */
    private function applyTenant(QueryBuilder $qb, SearchSchema $schema, array $joins, ParameterNamer $namer): void
    {
        if ($schema->tenantScope !== null) {
            $this->applyDeclaredScope($qb, $schema, $schema->tenantScope, $namer);

            return;
        }

        if (!$this->tenantEnabled || $this->tenants === null) {
            return;
        }

        // Fail closed: enabled isolation with no tenant would otherwise run the
        // query without the predicate and return every tenant's rows.
        $tenant = $this->tenants->getTenantId();
        if ($tenant === null) {
            throw TenantNotResolvedException::forQuery($schema->id);
        }

        $name = $namer->next();
        $qb->setParameter($name, $tenant);
        $qb->andWhere(sprintf('%s.%s = :%s', $schema->alias, $this->tenantColumn, $name));

        if (!$this->tenantPropagatesToJoins) {
            return;
        }

        foreach ($joins as $join) {
            $qb->andWhere(sprintf('%s.%s = :%s', $join->alias, $this->tenantColumn, $name));
        }
    }

    /**
     * A schema's own scope (ADR 0003). It applies even when global isolation is off: a schema that declares a scope
     * never runs without it. No tenant refuses the query, and an exclusive scope refuses every tenant but its own.
     * Joins were scoped in applyJoins(), in their ON clauses.
     */
    private function applyDeclaredScope(QueryBuilder $qb, SearchSchema $schema, TenantScope $scope, ParameterNamer $namer): void
    {
        $tenant = $this->tenants?->getTenantId();
        if ($tenant === null) {
            throw TenantNotResolvedException::forQuery($schema->id);
        }

        if ($scope->isExclusive()) {
            if ((string) $tenant !== (string) $scope->tenantId) {
                throw TenantScopeDeniedException::forQuery($schema->id);
            }

            return;
        }

        $name = $namer->next();
        $qb->setParameter($name, $tenant);
        $qb->andWhere(sprintf('%s.%s = :%s', $schema->alias, $scope->column, $name));
    }

    private function applyFilters(QueryBuilder $qb, SearchSchema $schema, Criteria $criteria, ParameterNamer $namer): void
    {
        foreach ($criteria->filters() as $filter) {
            $field = $schema->field($filter->field);

            if (!$field->isFilterable()) {
                continue;
            }

            $qb->andWhere($this->predicates->compile($qb, $field, $filter, $namer));
        }
    }

    /**
     * The only place the modes differ. Joins and conditions above are shared,
     * so a listing and its count cannot drift apart.
     */
    private function applyProjection(
        QueryBuilder $qb,
        SearchSchema $schema,
        Criteria $criteria,
        QueryMode $mode,
        bool $fansOut,
    ): void {
        if ($mode === QueryMode::COUNT) {
            $qb->select($this->fanout->countExpression($schema, $fansOut));

            return;
        }

        if ($mode === QueryMode::AGGREGATE) {
            $this->fanout->guardAggregate($schema, $fansOut);
            $this->applyAggregate($qb, $schema, $criteria, $fansOut);

            return;
        }

        foreach ($criteria->touchedFields() as $name) {
            $select = $schema->has($name) ? $schema->field($name)->select() : null;
            if ($select !== null) {
                $qb->addSelect($select);
            }
        }

        if ($criteria->sorting !== null && $schema->has($criteria->sorting->field)) {
            $qb->addOrderBy(
                $schema->field($criteria->sorting->field)->column(),
                strtoupper($criteria->sorting->direction)
            );
        }

        $grouping = $this->fanout->listGrouping($schema, $fansOut);
        if ($grouping !== null) {
            $qb->addGroupBy($grouping);
        }
    }

    /**
     * "How many of each", over exactly the rows the filters left standing.
     *
     * The same joins and the same conditions as the listing, because a tally
     * that disagrees with the list it sits above is worse than no tally.
     *
     * Result aliases are a fixed namespace rather than the configurable
     * prefix: they live in a result set, not in a document, so they cannot
     * collide with anything the host owns - and a caller reading them wants
     * one name, not a name that moves with configuration.
     *
     * Ordered by the tally, descending. A statistics panel is read from the
     * top, and whatever sort the operator chose for the listing answers a
     * different question.
     */
    private function applyAggregate(
        QueryBuilder $qb,
        SearchSchema $schema,
        Criteria $criteria,
        bool $fansOut,
    ): void {
        $position = 0;

        foreach ($criteria->grouping->fields as $name) {
            if (!$schema->has($name)) {
                continue;
            }

            $column = $schema->field($name)->column();

            $qb->addSelect(sprintf('%s AS %s%d', $column, self::GROUP_ALIAS, $position++));
            $qb->addGroupBy($column);
        }

        if ($position === 0) {
            throw EmptyGroupingException::forSchema($schema->id);
        }

        $qb->addSelect(sprintf('%s AS %s', $this->fanout->countExpression($schema, $fansOut), self::COUNT_ALIAS));
        $qb->addOrderBy(self::COUNT_ALIAS, 'DESC');
    }
}
