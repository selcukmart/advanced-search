<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Http;

use Doctrine\DBAL\DriverManager;
use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Query\{DbalQueryAdapter, FanoutGuard, JoinResolver, PredicateCompiler};
use MartCode\AdvancedSearch\SavedSearch\{DbalSavedSearchStore, SavedSearch};
use MartCode\AdvancedSearch\Schema\{SearchSchemaBuilder, SearchSchemaFactory, SearchSchemaInterface, SearchSchemaRegistry};
use MartCode\AdvancedSearch\Http\SearchFactory;
use MartCode\AdvancedSearch\State\StatelessStore;
use MartCode\AdvancedSearch\Type\{TextType, TypeRegistry};
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * A saved search is a token that does not expire.
 *
 * Which is why it reuses the state token's own path instead of growing a
 * second way to restore a search: one link shape, one restore, one place to
 * get it wrong.
 */
final class SavedSearchTokenTest extends TestCase
{
    private DbalSavedSearchStore $saved;
    private SearchFactory $factory;

    protected function setUp(): void
    {
        $schema = new class implements SearchSchemaInterface {
            public function build(SearchSchemaBuilder $b): void
            {
                $b->from('duplicate_match', 'm')->add('brans', TextType::class, ['column' => 'm.brans_id_low']);
            }
        };

        $schemas = new class ($schema) implements ContainerInterface {
            public function __construct(private readonly SearchSchemaInterface $schema)
            {
            }

            public function has(string $id): bool
            {
                return $id === $this->schema::class;
            }

            public function get(string $id): object
            {
                return $this->schema;
            }
        };

        $registry = new SearchSchemaRegistry($schemas, new SearchSchemaFactory(TypeRegistry::withDefaults()));

        $this->schemaClass = $schema::class;

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->saved = new DbalSavedSearchStore($connection, 'mas_saved_search');
        $this->saved->install();

        $locator = new class implements ContainerInterface {
            public function has(string $id): bool { return false; }
            public function get(string $id): object { throw new \RuntimeException($id); }
        };

        $this->factory = new SearchFactory(
            $registry,
            new CriteriaFactory(),
            new StatelessStore(),
            new DbalQueryAdapter(new JoinResolver(), new PredicateCompiler($locator), new FanoutGuard()),
            new ViewFactory(4, 'search_query', 'mas', $this->saved),
            'search_query',
            $this->saved,
        );

    }

    private string $schemaClass;

    public function testAKeptSearchOpensFromItsLink(): void
    {
        $this->saved->save(new SavedSearch(
            token: 'kalici',
            schemaId: $this->schemaClass,
            scope: 'duplicate_registration_listing',
            title: 'Voleybol',
            // The same shape the state store persists - one persistent format,
            // not two. Readable: field names and values, no SQL.
            criteria: ['filters' => [['field' => 'brans', 'predicate' => 'contains', 'value' => '368']]],
        ));

        $request = Request::create('/?search_query=kalici');
        $request->attributes->set('_route', 'duplicate_registration_listing');

        $search = $this->factory->create($this->schemaClass, $request);

        self::assertTrue($search->isActive());
        self::assertSame('368', $search->getCriteria()->filter('brans')?->value);
    }

    public function testAnUnknownTokenStillOpensThePageUnfiltered(): void
    {
        // A stale bookmark must not become a 500.
        $request = Request::create('/?search_query=boyle-bir-sey-yok');
        $request->attributes->set('_route', 'duplicate_registration_listing');

        self::assertFalse($this->factory->create($this->schemaClass, $request)->isActive());
    }

    public function testKeptSearchesReachTheView(): void
    {
        $this->saved->save(new SavedSearch(
            token: 'a', schemaId: $this->schemaClass, scope: 'duplicate_registration_listing',
            title: 'Voleybol', criteria: [],
        ));
        $this->saved->save(new SavedSearch(
            token: 'b', schemaId: $this->schemaClass, scope: 'duplicate_registration_listing',
            title: 'Şube kırılımı', criteria: [], type: SavedSearch::GROUPING,
        ));

        $request = Request::create('/');
        $request->attributes->set('_route', 'duplicate_registration_listing');
        $view = $this->factory->create($this->schemaClass, $request)->createView();

        // Two menus, not one with a flag: they answer two different questions.
        self::assertCount(1, $view->savedSearches);
        self::assertCount(1, $view->savedGroupings);
        self::assertSame('Şube kırılımı', $view->savedGroupings[0]->title);
    }

    public function testAnotherScreensKeptSearchesDoNotLeakIn(): void
    {
        $this->saved->save(new SavedSearch(
            token: 'a', schemaId: $this->schemaClass, scope: 'baska_ekran', title: 'X', criteria: [],
        ));

        $request = Request::create('/');
        $request->attributes->set('_route', 'duplicate_registration_listing');

        self::assertSame([], $this->factory->create($this->schemaClass, $request)->createView()->savedSearches);
    }
}
