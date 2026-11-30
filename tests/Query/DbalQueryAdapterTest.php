<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Query;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Query\QueryBuilder;
use MartCode\AdvancedSearch\Criteria\Criteria;
use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Exception\FanoutException;
use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Exception\TenantNotResolvedException;
use MartCode\AdvancedSearch\Exception\TenantScopeDeniedException;
use MartCode\AdvancedSearch\Query\DbalQueryAdapter;
use MartCode\AdvancedSearch\Query\FanoutGuard;
use MartCode\AdvancedSearch\Query\JoinResolver;
use MartCode\AdvancedSearch\Query\PredicateCompiler;
use MartCode\AdvancedSearch\Query\QueryMode;
use MartCode\AdvancedSearch\Schema\Cardinality;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\Storage;
use MartCode\AdvancedSearch\Tenant\JoinScope;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use MartCode\AdvancedSearch\Tenant\TenantScope;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DbalQueryAdapterTest extends TestCase
{
    private function qb(): QueryBuilder
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])
            ->createQueryBuilder()
            ->select('m.*');
    }

    /**
     * Shaped after the first consuming screen: a pair table with two sides,
     * each reaching the person and their identity, plus a fanning-out
     * membership table. Exactly the case the plan said Digital Form was too
     * small to exercise.
     */
    private function schema(): SearchSchema
    {
        return (new SearchSchemaBuilder('duplicates', TypeRegistry::withDefaults()))
            ->from('duplicate_match', 'm')

            ->join(table: 'kisi', alias: 'lo', on: 'lo.id = m.kisi_id_low', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_low')
            ->join(table: 'huviyet', alias: 'hl', on: 'hl.id = lo.huv_id', cardinality: Cardinality::MANY_TO_ONE, dependsOn: 'kisi_low', name: 'huviyet_low')
            ->join(table: 'kisi', alias: 'hi', on: 'hi.id = m.kisi_id_high', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_high')
            ->join(table: 'kume_iliskileri', alias: 'ku', on: 'ku.kisi_id = lo.id', cardinality: Cardinality::ONE_TO_MANY, dependsOn: 'kisi_low', name: 'kume')

            ->add('kural', ChoiceType::class, ['column' => 'm.rule', 'choices' => [], 'groupable' => true])
            ->add('ad', TextType::class, ['column' => 'hl.ad', 'needsJoin' => 'huviyet_low', 'select' => 'hl.ad AS AD', 'orderable' => true])
            ->add('soyad', TextType::class, ['column' => 'hl.soyad', 'needsJoin' => 'huviyet_low'])
            ->add('karsi_ad', TextType::class, ['column' => 'hi.id', 'needsJoin' => 'kisi_high'])
            ->add('kume', ChoiceType::class, ['column' => 'ku.nesne_id', 'needsJoin' => 'kume', 'choices' => [], 'groupable' => true])
            ->add('tespit', DateRangeType::class, ['column' => 'm.detected_at', 'storage' => Storage::UNIX, 'orderable' => true])
            ->add('telefon', TextType::class, ['column' => 'hl.cep_tel', 'needsJoin' => 'huviyet_low', 'strategy' => 'phone'])
            ->build();
    }

    private function adapter(
        ?TenantProviderInterface $tenants = null,
        bool $tenantEnabled = false,
        string $onAggregate = FanoutGuard::THROW,
        bool $propagateToJoins = true,
    ): DbalQueryAdapter {
        return new DbalQueryAdapter(
            new JoinResolver(),
            new PredicateCompiler(null, 'like', 'tr'),
            new FanoutGuard($onAggregate),
            $tenants,
            $tenantEnabled,
            'company_id',
            $propagateToJoins,
        );
    }

    private function criteria(array $query): Criteria
    {
        return (new CriteriaFactory())->fromRequest($this->schema(), Request::create('/', 'GET', $query));
    }

    private function sql(array $query, QueryMode $mode = QueryMode::LIST): string
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria($query), $mode);

        return $qb->getSQL();
    }

    // ------------------------------------------------------------ pruning

    public function testNoFilterMeansNoJoin(): void
    {
        // Sixty declared filters, none submitted, no joins. This is the whole
        // argument for the bundle.
        $sql = $this->sql([]);

        self::assertStringNotContainsString('JOIN', $sql);
        self::assertStringContainsString('FROM duplicate_match m', $sql);
    }

    public function testFilteringOnTheBaseTableJoinsNothing(): void
    {
        self::assertStringNotContainsString('JOIN', $this->sql(['s' => ['kural' => '3']]));
    }

    public function testOnlyTheReachedBranchIsJoined(): void
    {
        $sql = $this->sql(['s' => ['ad' => 'ahmet']]);

        self::assertStringContainsString('kisi lo', $sql);
        self::assertStringContainsString('huviyet hl', $sql);
        // The other side of the pair and the membership table were not asked
        // for and must not appear.
        self::assertStringNotContainsString('kisi hi', $sql);
        self::assertStringNotContainsString('kume_iliskileri', $sql);
    }

    public function testDependencyIsJoinedBeforeItsDependent(): void
    {
        $sql = $this->sql(['s' => ['ad' => 'ahmet']]);

        self::assertLessThan(strpos($sql, 'huviyet hl'), strpos($sql, 'kisi lo'));
    }

    public function testTwoFieldsSharingAJoinProduceOneJoin(): void
    {
        // In the old engine each field repeated the join as a SQL string and a
        // whitespace difference produced a second join and a silent fan-out.
        $sql = $this->sql(['s' => ['ad' => 'ahmet', 'soyad' => 'yılmaz']]);

        self::assertSame(1, substr_count($sql, 'huviyet hl'));
        self::assertSame(1, substr_count($sql, 'kisi lo'));
    }

    public function testSameTableJoinedTwiceUnderDifferentNames(): void
    {
        $sql = $this->sql(['s' => ['ad' => 'ahmet', 'karsi_ad' => '5']]);

        self::assertStringContainsString('kisi lo', $sql);
        self::assertStringContainsString('kisi hi', $sql);
    }

    public function testSortingPullsItsOwnJoin(): void
    {
        // A sorted column behind a join nobody pulled in makes the query fail,
        // which is why sorting is part of the criteria and not a separate pass.
        self::assertStringContainsString('huviyet hl', $this->sql(['sort' => 'ad']));
    }

    public function testGroupingPullsItsOwnJoin(): void
    {
        self::assertStringContainsString('kume_iliskileri ku', $this->sql(['g' => ['kume']]));
    }

    // ------------------------------------------------------------- security

    public function testEveryValueIsABoundParameter(): void
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria([
            's' => ['ad' => "O'Brien", 'kural' => '3'],
        ]), QueryMode::LIST);

        self::assertStringNotContainsString("O'Brien", $qb->getSQL());
        self::assertNotEmpty($qb->getParameters());
    }

    public function testParameterNamesDoNotComeFromInput(): void
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria(['s' => ['ad' => 'x']]), QueryMode::LIST);

        foreach (array_keys($qb->getParameters()) as $name) {
            self::assertMatchesRegularExpression('/^mas_\d+$/', (string)$name);
        }
    }

    // ------------------------------------------------------------- fan-out

    public function testListWithFanoutGroupsByTheBaseIdentifier(): void
    {
        $sql = $this->sql(['s' => ['kume' => '7']]);

        self::assertStringContainsString('GROUP BY m.id', $sql);
    }

    public function testListWithoutFanoutDoesNotGroup(): void
    {
        self::assertStringNotContainsString('GROUP BY', $this->sql(['s' => ['ad' => 'ahmet']]));
    }

    public function testCountWithFanoutCountsDistinctBaseRows(): void
    {
        // Without DISTINCT the count and the listing disagree: the listing
        // groups the duplicates away, the count does not, and the last page
        // comes up empty.
        self::assertStringContainsString(
            'COUNT(DISTINCT m.id)',
            $this->sql(['s' => ['kume' => '7']], QueryMode::COUNT)
        );
    }

    public function testCountWithoutFanoutIsAPlainCount(): void
    {
        self::assertStringContainsString('COUNT(*)', $this->sql(['s' => ['ad' => 'a']], QueryMode::COUNT));
    }

    public function testAggregateOverAFanningJoinRefuses(): void
    {
        $this->expectException(FanoutException::class);

        $this->sql(['s' => ['kume' => '7']], QueryMode::AGGREGATE);
    }

    public function testAggregateIsFineWithoutFanout(): void
    {
        // 'kural' sits on the base table, so grouping by it pulls no join at
        // all and nothing can fan out.
        $sql = $this->sql(['s' => ['ad' => 'a'], 'g' => ['kural']], QueryMode::AGGREGATE);

        self::assertStringContainsString('GROUP BY m.rule', $sql);
        self::assertStringContainsString(DbalQueryAdapter::COUNT_ALIAS, $sql);
    }

    public function testAggregateGroupsByTheRequestedColumnAndTallies(): void
    {
        $sql = $this->sql(['g' => ['kural']], QueryMode::AGGREGATE);

        self::assertStringContainsString('m.rule AS ' . DbalQueryAdapter::GROUP_ALIAS . '0', $sql);
        // Read from the top: a statistics panel wants the big ones first.
        self::assertStringContainsString('ORDER BY ' . DbalQueryAdapter::COUNT_ALIAS . ' DESC', $sql);
    }

    public function testAggregateCarriesTheSameFiltersAsTheListing(): void
    {
        // A tally that disagrees with the list above it is worse than no tally.
        $sql = $this->sql(['s' => ['ad' => 'ahmet'], 'g' => ['kural']], QueryMode::AGGREGATE);

        self::assertStringContainsString('hl.ad', $sql);
        self::assertStringContainsString('GROUP BY', $sql);
    }

    public function testAggregateOverAOneToManyJoinRefuses(): void
    {
        // Grouping by a column behind a one-to-many join inflates every tally.
        $this->expectException(\MartCode\AdvancedSearch\Exception\FanoutException::class);

        $this->sql(['g' => ['kume']], QueryMode::AGGREGATE);
    }

    public function testGroupingOnNothingGroupableRefusesInsteadOfCountingEverything(): void
    {
        // A stale saved search or a renamed field. A bare count over the whole
        // set would look like a result and answer a question nobody asked.
        $this->expectException(\MartCode\AdvancedSearch\Exception\EmptyGroupingException::class);

        $this->sql(['g' => ['boyle_bir_alan_yok']], QueryMode::AGGREGATE);
    }

    public function testDistinctModeAllowsTheAggregate(): void
    {
        $qb = $this->qb();
        $adapter = $this->adapter(onAggregate: FanoutGuard::DISTINCT);

        $adapter->apply($qb, $this->schema(), $this->criteria(['s' => ['kume' => '7'], 'g' => ['kume']]), QueryMode::AGGREGATE);

        self::assertStringContainsString('kume_iliskileri', $qb->getSQL());
    }

    // ------------------------------------------------------- list = count

    public function testListAndCountShareJoinsAndConditions(): void
    {
        // Two code paths that drift produce a page number nobody can reach,
        // and the drift is invisible until someone pages to the end.
        $query = ['s' => ['ad' => 'ahmet', 'kume' => '7']];

        $list = $this->sql($query, QueryMode::LIST);
        $count = $this->sql($query, QueryMode::COUNT);

        // The listing groups by the base id because of the fanning join; the
        // count says COUNT(DISTINCT) instead. Everything before that must be
        // identical.
        $whereOf = static function (string $sql): string {
            $sql = substr($sql, (int)strpos($sql, 'WHERE'));
            $groupBy = strpos($sql, 'GROUP BY');

            return rtrim($groupBy === false ? $sql : substr($sql, 0, $groupBy));
        };

        self::assertSame($whereOf($list), $whereOf($count));
        self::assertSame(substr_count($list, 'JOIN'), substr_count($count, 'JOIN'));
        self::assertStringContainsString('GROUP BY m.id', $list);
        self::assertStringContainsString('COUNT(DISTINCT m.id)', $count);
    }

    public function testCountCarriesNoOrderBy(): void
    {
        self::assertStringNotContainsString('ORDER BY', $this->sql(['sort' => 'ad'], QueryMode::COUNT));
    }

    // --------------------------------------------------------------- values

    public function testUnixStorageConvertsTheBoundToATimestamp(): void
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria([
            's' => ['tespit' => ['from' => '01.03.2026', 'to' => '']],
        ]), QueryMode::LIST);

        // Criteria hold a date; the column wants an integer. Doing this here
        // rather than in the criteria is what lets a saved search survive the
        // column changing how it stores time.
        self::assertSame((new \DateTimeImmutable('2026-03-01 00:00:00'))->getTimestamp(), array_values($qb->getParameters())[0]);
    }

    public function testTurkishFoldingProducesSeveralPatterns(): void
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria(['s' => ['ad' => 'seyma']]), QueryMode::LIST);

        self::assertGreaterThan(1, \count($qb->getParameters()));
        self::assertStringContainsString(' OR ', $qb->getSQL());
    }

    public function testPhoneMatchesOnSignificantDigits(): void
    {
        $qb = $this->qb();
        $this->adapter()->apply($qb, $this->schema(), $this->criteria([
            's' => ['telefon' => '+90 (532) 123 45 67'],
        ]), QueryMode::LIST);

        self::assertSame('%5321234567', array_values($qb->getParameters())[0]);
    }

    public function testSelectContributionOnlyArrivesWithItsField(): void
    {
        self::assertStringContainsString('hl.ad AS AD', $this->sql(['s' => ['ad' => 'a']]));
        self::assertStringNotContainsString('hl.ad AS AD', $this->sql(['s' => ['kural' => '3']]));
    }

    // ------------------------------------------------------------- tenant

    public function testTenantPredicateReachesEveryJoinedTable(): void
    {
        // Hand-written per declaration in the old engine, and therefore a
        // thing you could forget on one join out of six.
        $qb = $this->qb();
        $tenants = new class implements TenantProviderInterface {
            public function getTenantId(): int|string|null
            {
                return 42;
            }
        };

        $this->adapter($tenants, true)->apply($qb, $this->schema(), $this->criteria(['s' => ['ad' => 'a']]), QueryMode::LIST);
        $sql = $qb->getSQL();

        self::assertStringContainsString('m.company_id = :mas_0', $sql);
        self::assertStringContainsString('lo.company_id = :mas_0', $sql);
        self::assertStringContainsString('hl.company_id = :mas_0', $sql);
    }

    public function testTenantIsAbsentWhenDisabled(): void
    {
        self::assertStringNotContainsString('company_id', $this->sql(['s' => ['ad' => 'a']]));
    }

    private function tenant(int|string|null $id): TenantProviderInterface
    {
        return new class($id) implements TenantProviderInterface {
            public function __construct(private readonly int|string|null $id)
            {
            }

            public function getTenantId(): int|string|null
            {
                return $this->id;
            }
        };
    }

    public function testEnabledIsolationWithoutATenantRefusesToQuery(): void
    {
        // Returning without the predicate would read every tenant's rows.
        $this->expectException(TenantNotResolvedException::class);

        $this->adapter($this->tenant(null), true)
            ->apply($this->qb(), $this->schema(), $this->criteria(['s' => ['ad' => 'a']]), QueryMode::LIST);
    }

    public function testTheRefusalHappensEvenWithoutAnyFilter(): void
    {
        // No filter still lists rows, so it still needs the tenant.
        $this->expectException(TenantNotResolvedException::class);

        $this->adapter($this->tenant(null), true)
            ->apply($this->qb(), $this->schema(), $this->criteria([]), QueryMode::COUNT);
    }

    public function testDisabledIsolationIgnoresAProviderThatExists(): void
    {
        // The single-tenant host: a provider may be wired, isolation is off.
        $qb = $this->qb();
        $this->adapter($this->tenant(42), false)
            ->apply($qb, $this->schema(), $this->criteria(['s' => ['ad' => 'a']]), QueryMode::LIST);

        self::assertStringNotContainsString('company_id', $qb->getSQL());
    }

    public function testTenantStaysOnTheBaseTableWhenPropagationIsOff(): void
    {
        $qb = $this->qb();
        $this->adapter($this->tenant(42), true, FanoutGuard::THROW, false)
            ->apply($qb, $this->schema(), $this->criteria(['s' => ['ad' => 'a']]), QueryMode::LIST);
        $sql = $qb->getSQL();

        self::assertStringContainsString('m.company_id = :mas_0', $sql);
        self::assertStringNotContainsString('lo.company_id', $sql);
        self::assertStringNotContainsString('hl.company_id', $sql);
    }

    // ------------------------------------------------------- declared scope (ADR 0003)

    /**
     * Shaped after a list of the tenant table itself: the base table is the tenant table itself and has no tenant column; the
     * parent is a self-join bound by key; the owner lives in a table that has one.
     */
    private function companySchema(TenantScope $scope): SearchSchema
    {
        return (new SearchSchemaBuilder('companies', TypeRegistry::withDefaults()))
            ->from('company', 'c')
            ->scope($scope)
            ->join(table: 'company', alias: 'p', on: 'p.id = c.ebeveyn_id', cardinality: Cardinality::MANY_TO_ONE, name: 'parent', scope: JoinScope::boundByOn())
            ->join(table: 'kisi', alias: 'k', on: 'k.id = c.owner_id', cardinality: Cardinality::MANY_TO_ONE, name: 'owner')
            ->add('isim', TextType::class, ['column' => 'c.isim'])
            ->add('ust', TextType::class, ['column' => 'p.isim', 'needsJoin' => 'parent'])
            ->add('yetkili', TextType::class, ['column' => 'k.ad', 'needsJoin' => 'owner'])
            ->build();
    }

    /**
     * @param array<string, string> $search
     */
    private function companySql(TenantScope $scope, ?TenantProviderInterface $tenants, bool $tenantEnabled, array $search): string
    {
        $qb = $this->qb();
        $schema = $this->companySchema($scope);
        $criteria = (new CriteriaFactory())->fromRequest($schema, Request::create('/', 'GET', ['s' => $search]));
        $this->adapter($tenants, $tenantEnabled)->apply($qb, $schema, $criteria, QueryMode::LIST);

        return $qb->getSQL();
    }

    public function testADeclaredColumnReplacesTheConfiguredOne(): void
    {
        $sql = $this->companySql(TenantScope::column('dealer_id'), $this->tenant(42), true, ['isim' => 'a']);

        self::assertStringContainsString('c.dealer_id = :mas_0', $sql);
        self::assertStringNotContainsString('c.company_id', $sql);
    }

    public function testAnExclusiveScopeRunsForItsTenantWithoutARowPredicate(): void
    {
        $sql = $this->companySql(TenantScope::exclusiveTo(1), $this->tenant(1), true, ['isim' => 'a']);

        self::assertStringNotContainsString('company_id', $sql);
        self::assertStringNotContainsString('dealer_id', $sql);
    }

    public function testAnExclusiveScopeRefusesAnotherTenant(): void
    {
        // It adds no row predicate, so another tenant would see the exclusive list.
        $this->expectException(TenantScopeDeniedException::class);

        $this->companySql(TenantScope::exclusiveTo(1), $this->tenant(42), true, ['isim' => 'a']);
    }

    public function testADeclaredScopeRefusesWithoutATenant(): void
    {
        $this->expectException(TenantNotResolvedException::class);

        $this->companySql(TenantScope::exclusiveTo(1), $this->tenant(null), true, []);
    }

    public function testADeclaredScopeAppliesEvenWithIsolationOff(): void
    {
        // A schema that declares a scope never runs without it, whatever the host configured.
        self::assertStringContainsString(
            'c.dealer_id = :mas_0',
            $this->companySql(TenantScope::column('dealer_id'), $this->tenant(42), false, [])
        );

        $this->expectException(TenantNotResolvedException::class);
        $this->companySql(TenantScope::column('dealer_id'), null, false, []);
    }

    public function testJoinsFollowTheBaseRowInTheirOnClause(): void
    {
        $sql = $this->companySql(TenantScope::column('dealer_id'), $this->tenant(42), true, ['yetkili' => 'a']);

        // In ON, not WHERE: the LEFT join keeps companies without an owner.
        self::assertStringContainsString('LEFT JOIN kisi k ON (k.id = c.owner_id) AND k.company_id = c.id', $sql);
        self::assertStringNotContainsString('k.company_id = :', $sql);
    }

    public function testAJoinBoundByItsOnClauseGetsNoTenantPredicate(): void
    {
        $sql = $this->companySql(TenantScope::exclusiveTo(1), $this->tenant(1), true, ['ust' => 'a']);

        self::assertStringContainsString('LEFT JOIN company p ON p.id = c.ebeveyn_id', $sql);
        self::assertStringNotContainsString('p.company_id', $sql);
    }

    public function testAScopeColumnMustBeAPlainColumnName(): void
    {
        // It goes into SQL as written.
        $this->expectException(InvalidSchemaException::class);

        TenantScope::column('dealer_id = 1 OR 1');
    }
}
