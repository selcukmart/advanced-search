<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\DependencyInjection;

use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\StatelessStore;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use MartCode\AdvancedSearch\Query\CustomPredicateInterface;
use MartCode\AdvancedSearch\Http\WriteGuardInterface;
use MartCode\AdvancedSearch\SavedSearch\DbalSavedSearchStore;
use MartCode\AdvancedSearch\SavedSearch\SavedSearchStoreInterface;
use MartCode\AdvancedSearch\State\ViewerProviderInterface;
use MartCode\AdvancedSearch\Type\SearchTypeInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class MartCodeAdvancedSearchExtension extends Extension
{
    public const PREFIX = 'martcode_advanced_search';

    /**
     * @param array<array-key, mixed> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__) . '/Resources/config')))
            ->load('services.php');

        /*
         * The table name follows the prefix unless it was set explicitly, so
         * the one knob really does regenerate the whole namespace - including
         * the part that lives in the database.
         */
        $config['saved_searches']['table'] ??= $config['prefix'] . '_saved_search';

        $this->flatten($container, self::PREFIX, $config);

        /*
         * Autoconfiguration: an application declares a schema or a custom type
         * by implementing the interface, with no tag to remember. Forgetting
         * the tag would mean the screen renders without the field - the exact
         * silent failure this bundle exists to remove.
         */
        $container->registerForAutoconfiguration(SearchSchemaInterface::class)
            ->addTag('martcode_advanced_search.schema');

        $container->registerForAutoconfiguration(SearchTypeInterface::class)
            ->addTag('martcode_advanced_search.type');

        $container->registerForAutoconfiguration(CustomPredicateInterface::class)
            ->addTag('martcode_advanced_search.predicate');

        /*
         * Saved searches are off by default, and then the bundle's own table
         * service is not defined at all - the factories take null and the
         * menus stay empty. Defining it regardless would demand a database
         * connection from an application that asked for none.
         */
        if (!$config['saved_searches']['enabled']) {
            $container->removeDefinition(DbalSavedSearchStore::class);
            $container->removeAlias(SavedSearchStoreInterface::class);
        }

        /*
         * An application that already keeps saved searches, or that knows who
         * is looking, implements one of these and the alias moves to it.
         */
        if ($config['saved_searches']['store'] !== null) {
            $container->setAlias(SavedSearchStoreInterface::class, $config['saved_searches']['store'])->setPublic(true);
        }

        if ($config['saved_searches']['write_guard'] !== null) {
            $container->setAlias(WriteGuardInterface::class, $config['saved_searches']['write_guard'])->setPublic(true);
        }

        if ($config['saved_searches']['viewer_provider'] !== null) {
            $container->setAlias(ViewerProviderInterface::class, $config['saved_searches']['viewer_provider'])->setPublic(true);
        }

        /*
         * The tenant provider is an alias, not a parameter: the host
         * application's implementation can depend on anything it likes and the
         * bundle never learns its class.
         */
        $container->setAlias(SearchStateStoreInterface::class, match ($config['state']['store']) {
            'stateless' => StatelessStore::class,
            default => SessionStore::class,
        });

        if ($config['tenant']['enabled']) {
            $container->setAlias(TenantProviderInterface::class, $config['tenant']['provider']);
        }
    }

    public function getAlias(): string
    {
        return self::PREFIX;
    }

    /**
     * Exposes the tree as dotted parameters: martcode_advanced_search.text.strategy
     *
     * @param array<string, mixed> $config
     */
    private function flatten(ContainerBuilder $container, string $prefix, array $config): void
    {
        foreach ($config as $key => $value) {
            $name = $prefix . '.' . $key;

            if (\is_array($value) && $value !== [] && !array_is_list($value)) {
                $this->flatten($container, $name, $value);

                continue;
            }

            $container->setParameter($name, $value);
        }
    }
}
