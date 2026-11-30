<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\DependencyInjection;

use MartCode\AdvancedSearch\DependencyInjection\MartCodeAdvancedSearchExtension;
use MartCode\AdvancedSearch\Query\CustomPredicateInterface;
use MartCode\AdvancedSearch\Query\DbalQueryAdapter;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Schema\SearchSchemaRegistry;
use MartCode\AdvancedSearch\Type\SearchTypeInterface;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use MartCode\AdvancedSearch\Http\SearchFactory;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\StatelessStore;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The container has to compile for real, not just be configured. A tagged
 * locator that never resolves would only surface on the first request.
 */
final class ServiceWiringTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new MartCodeAdvancedSearchExtension())->load([$config], $container);

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function compile(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();

        // Framework services the bundle leans on. Present in any real
        // application; stubbed here so the compile is about our wiring.
        $container->register('request_stack', RequestStack::class);
        $container->register('twig', Environment::class)
            ->setArguments([new Definition(ArrayLoader::class)]);

        (new MartCodeAdvancedSearchExtension())->load([$config], $container);
        $container->getDefinition(TypeRegistry::class)->setPublic(true);
        $container->compile();

        return $container;
    }

    public function testContainerCompiles(): void
    {
        self::assertInstanceOf(SearchSchemaRegistry::class, $this->compile()->get(SearchSchemaRegistry::class));
    }

    public function testQueryAdapterResolvesWithItsConfiguration(): void
    {
        self::assertInstanceOf(DbalQueryAdapter::class, $this->compile()->get(DbalQueryAdapter::class));
    }

    public function testSearchFactoryResolves(): void
    {
        self::assertInstanceOf(SearchFactory::class, $this->compile()->get(SearchFactory::class));
    }

    public function testStateStoreFollowsTheConfiguration(): void
    {
        // Checked before compiling: the compiler resolves aliases away.
        self::assertSame(
            SessionStore::class,
            (string)$this->load()->getAlias(SearchStateStoreInterface::class)
        );

        self::assertSame(
            StatelessStore::class,
            (string)$this->load(['state' => ['store' => 'stateless']])->getAlias(SearchStateStoreInterface::class)
        );
    }

    public function testFourTypesShipRegistered(): void
    {
        $registry = $this->compile()->get(TypeRegistry::class);
        \assert($registry instanceof TypeRegistry);

        self::assertCount(4, $registry->names());
    }

    public function testInterfacesAreAutoconfigured(): void
    {
        // An application adds a schema by implementing the interface. Having
        // to remember a tag would reintroduce the failure this bundle removes:
        // a field declared in source that never reaches the screen.
        $autoconfigured = $this->load()->getAutoconfiguredInstanceof();

        self::assertArrayHasKey(SearchSchemaInterface::class, $autoconfigured);
        self::assertArrayHasKey(SearchTypeInterface::class, $autoconfigured);
        self::assertArrayHasKey(CustomPredicateInterface::class, $autoconfigured);
    }
}
