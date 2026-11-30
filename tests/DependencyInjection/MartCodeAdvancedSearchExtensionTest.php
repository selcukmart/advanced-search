<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\DependencyInjection;

use MartCode\AdvancedSearch\DependencyInjection\MartCodeAdvancedSearchExtension;
use MartCode\AdvancedSearch\Tenant\NullTenantProvider;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class MartCodeAdvancedSearchExtensionTest extends TestCase
{
    private function load(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new MartCodeAdvancedSearchExtension())->load([$config], $container);

        return $container;
    }

    public function testAliasMatchesTheConfigurationRoot(): void
    {
        self::assertSame('martcode_advanced_search', (new MartCodeAdvancedSearchExtension())->getAlias());
    }

    public function testTreeIsExposedAsDottedParameters(): void
    {
        $container = $this->load(['text' => ['strategy' => 'collation']]);

        self::assertSame('collation', $container->getParameter('martcode_advanced_search.text.strategy'));
        self::assertSame(4, $container->getParameter('martcode_advanced_search.layout.columns'));
        self::assertSame('desc', $container->getParameter('martcode_advanced_search.sorting.default_direction.date'));
    }

    public function testSingleTenantApplicationsGetTheNullProvider(): void
    {
        $container = $this->load();

        self::assertTrue($container->hasAlias(TenantProviderInterface::class));
        self::assertSame(
            NullTenantProvider::class,
            (string)$container->getAlias(TenantProviderInterface::class)
        );
    }

    public function testConfiguredProviderReplacesTheAlias(): void
    {
        // The bundle never learns the class behind the service id.
        $container = $this->load([
            'tenant' => ['enabled' => true, 'provider' => 'app.search.tenant_provider'],
        ]);

        self::assertSame(
            'app.search.tenant_provider',
            (string)$container->getAlias(TenantProviderInterface::class)
        );
    }
}
