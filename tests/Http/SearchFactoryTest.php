<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Http;

use Doctrine\DBAL\DriverManager;
use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Http\Search;
use MartCode\AdvancedSearch\Http\SearchFactory;
use MartCode\AdvancedSearch\Query\DbalQueryAdapter;
use MartCode\AdvancedSearch\Query\FanoutGuard;
use MartCode\AdvancedSearch\Query\JoinResolver;
use MartCode\AdvancedSearch\Query\PredicateCompiler;
use MartCode\AdvancedSearch\Query\QueryMode;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Schema\SearchSchemaRegistry;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\StatelessStore;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class SearchFactoryTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function schemaClass(): string
    {
        return TestSchema::class;
    }

    private function registry(): SearchSchemaRegistry
    {
        $schemas = new class implements ContainerInterface {
            public function has(string $id): bool
            {
                return $id === TestSchema::class;
            }

            public function get(string $id): object
            {
                return new TestSchema();
            }
        };

        return new SearchSchemaRegistry($schemas, new SearchSchemaFactory(TypeRegistry::withDefaults()));
    }

    private function factory(?SearchStateStoreInterface $store = null): SearchFactory
    {
        return new SearchFactory(
            $this->registry(),
            new CriteriaFactory(),
            $store ?? $this->sessionStore(),
            new DbalQueryAdapter(new JoinResolver(), new PredicateCompiler(), new FanoutGuard()),
            new ViewFactory(),
        );
    }

    private function sessionStore(): SessionStore
    {
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);

        return new SessionStore($stack);
    }

    private function request(string $method, array $query = [], array $body = []): Request
    {
        $request = Request::create('/admin/duplicate-registration', $method, $method === 'POST' ? $body : $query);

        if ($method === 'POST' && $query !== []) {
            $request = Request::create(
                '/admin/duplicate-registration?' . http_build_query($query),
                'POST',
                $body
            );
        }

        $request->setSession($this->session);

        return $request;
    }

    // ------------------------------------------------------------------ PRG

    public function testSubmissionRedirectsToATokenUrl(): void
    {
        // Without the hop a refresh re-runs the search and the URL never
        // becomes something an operator can send to a colleague.
        $search = $this->factory()->create($this->schemaClass(), $this->request('POST', body: ['s' => ['ad' => 'ahmet']]));

        $response = $search->getRedirectResponse();

        self::assertNotNull($response);
        self::assertSame(302, $response->getStatusCode());
        self::assertMatchesRegularExpression(
            '#^/admin/duplicate-registration\?search_query=[0-9a-f]{32}$#',
            $response->getTargetUrl()
        );
    }

    public function testRedirectKeepsThePagesOwnParameters(): void
    {
        // ?tip=1 identifies the screen; dropping it lands the operator
        // somewhere else entirely.
        $search = $this->factory()->create(
            $this->schemaClass(),
            $this->request('POST', query: ['tip' => '1'], body: ['s' => ['ad' => 'ahmet']])
        );

        self::assertStringContainsString('tip=1', (string)$search->getRedirectResponse()?->getTargetUrl());
    }

    public function testTheStoredSearchComesBackOnTheFollowingGet(): void
    {
        $factory = $this->factory();
        $token = $this->tokenOf($factory->create($this->schemaClass(), $this->request('POST', body: ['s' => ['ad' => 'ahmet']])));

        $restored = $factory->create($this->schemaClass(), $this->request('GET', ['search_query' => $token]));

        self::assertNull($restored->getRedirectResponse());
        self::assertSame('ahmet', $restored->getCriteria()->filter('ad')?->value);
    }

    // ------------------------------------------------------------- sorting

    public function testSortingOnARestoredSearchKeepsTheFilters(): void
    {
        // The filters come from the token, the sort from the link just
        // clicked. Rebuilding from the request would drop the filters;
        // ignoring the request would freeze the sort.
        $factory = $this->factory();
        $token = $this->tokenOf($factory->create($this->schemaClass(), $this->request('POST', body: ['s' => ['ad' => 'ahmet']])));

        $sorted = $factory->create($this->schemaClass(), $this->request('GET', [
            'search_query' => $token,
            'sort' => 'ad',
            'dir' => 'desc',
        ]));

        self::assertSame('ahmet', $sorted->getCriteria()->filter('ad')?->value);
        self::assertSame('desc', $sorted->getCriteria()->sorting?->direction);
    }

    // --------------------------------------------------------------- reset

    public function testResetForgetsTheSearchAndLeavesTheTokenBehind(): void
    {
        $factory = $this->factory();
        $token = $this->tokenOf($factory->create($this->schemaClass(), $this->request('POST', body: ['s' => ['ad' => 'ahmet']])));

        $reset = $factory->create($this->schemaClass(), $this->request('GET', ['mas_reset' => '1', 'tip' => '1']));

        self::assertTrue($reset->getCriteria()->isEmpty());
        self::assertSame('/admin/duplicate-registration?tip=1', $reset->getRedirectResponse()?->getTargetUrl());

        $afterwards = $factory->create($this->schemaClass(), $this->request('GET', ['search_query' => $token]));
        self::assertTrue($afterwards->getCriteria()->isEmpty());
    }

    // ------------------------------------------------------ malformed input

    public function testAStaleTokenOpensThePageUnfilteredInsteadOfFailing(): void
    {
        $search = $this->factory()->create($this->schemaClass(), $this->request('GET', ['search_query' => 'artikyok']));

        self::assertTrue($search->getCriteria()->isEmpty());
        self::assertNull($search->getRedirectResponse());
    }

    public function testDeepLinksWorkWithoutAnyStoredState(): void
    {
        $search = $this->factory()->create($this->schemaClass(), $this->request('GET', ['durum' => '1']));

        self::assertSame('1', $search->getCriteria()->filter('durum')?->value);
    }

    // ---------------------------------------------------------- stateless

    public function testAStatelessStoreAnswersInPlaceWithNoRedirect(): void
    {
        // The documented trade: no shareable URL, and a refresh re-asks.
        $search = $this->factory(new StatelessStore())
            ->create($this->schemaClass(), $this->request('POST', body: ['s' => ['ad' => 'ahmet']]));

        self::assertNull($search->getRedirectResponse());
        self::assertSame('ahmet', $search->getCriteria()->filter('ad')?->value);
    }

    // --------------------------------------------------------------- usage

    public function testTheWholeThingDrivesAQuery(): void
    {
        $search = $this->factory()->create($this->schemaClass(), $this->request('GET', ['durum' => '1']));

        $qb = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])
            ->createQueryBuilder()
            ->select('m.*');

        $search->apply($qb, QueryMode::LIST);

        self::assertStringContainsString('FROM duplicate_match m', $qb->getSQL());
        self::assertNotEmpty($qb->getParameters());
        self::assertNotEmpty($search->createView()->fields);
    }

    private function tokenOf(Search $search): string
    {
        parse_str((string)parse_url((string)$search->getRedirectResponse()?->getTargetUrl(), PHP_URL_QUERY), $params);

        return (string)($params['search_query'] ?? '');
    }
}

final class TestSchema implements SearchSchemaInterface
{
    public function build(SearchSchemaBuilder $b): void
    {
        $b->from('duplicate_match', 'm')
          ->add('ad', TextType::class, ['column' => 'm.ad', 'orderable' => true])
          ->add('durum', ChoiceType::class, ['column' => 'm.status', 'choices' => [0 => 'Hayır', 1 => 'Evet']])
          ->bindQueryParam('durum');
    }
}
