<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * The configuration tree is deliberately strict: an unknown key stops the
 * container from compiling.
 *
 * This is the first lesson taken from the engine being replaced. There,
 * screens declared field types (`bigger_n_equal`, `select_manual`) that had no
 * implementation; the renderer failed `is_callable` and silently `continue`d,
 * so the fields never appeared and nobody noticed for years. Loud failure at
 * compile time is the whole point.
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $tree = new TreeBuilder('martcode_advanced_search');

        $tree->getRootNode()
            ->children()
                /*
                 * Every generated name derives from this: CSS classes, element
                 * ids, data attributes, the browser storage key and the
                 * default table names.
                 *
                 * The bundle is meant to drop into any Symfony application, so
                 * it can never assume a host's conventions - no borrowed
                 * globals, no borrowed stylesheet, no borrowed script. One
                 * knob regenerates the whole namespace, and two bundles could
                 * coexist on one page under different prefixes.
                 */
                ->scalarNode('prefix')
                    ->defaultValue('mas')
                    ->validate()
                        ->ifTrue(static fn ($v): bool => !\is_string($v) || preg_match('/^[a-z][a-z0-9_]{0,15}$/', $v) !== 1)
                        ->thenInvalid('The prefix must be 1-16 lowercase letters, digits or underscores, starting with a letter; it becomes part of CSS class names, element ids and table names.')
                    ->end()
                ->end()

                /*
                 * The bundle has no translator dependency, so the few strings
                 * it prints are configuration. An application that wants them
                 * translated overrides the theme's blocks.
                 */
                ->arrayNode('labels')
                    ->addDefaultsIfNotSet()
                    ->info('English by default. Set them here; for full translation, override the theme blocks.')
                    ->children()
                        ->scalarNode('title')->defaultValue('Advanced search')->end()
                        ->scalarNode('fields')->defaultValue('Fields')->end()
                        ->scalarNode('submit')->defaultValue('Search')->end()
                        ->scalarNode('reset')->defaultValue('Reset filters')->end()
                        ->scalarNode('grouping')->defaultValue('Statistics')->end()
                        ->scalarNode('searches')->defaultValue('Saved searches')->end()
                        ->scalarNode('groupings')->defaultValue('Statistics')->end()
                        ->scalarNode('copy')->defaultValue('Copy')->end()
                        ->scalarNode('copied')->defaultValue('Copied')->end()
                        ->scalarNode('save')->defaultValue('Save')->end()
                        ->scalarNode('prompt')->defaultValue('Name:')->end()
                        ->scalarNode('nothing_yet')->defaultValue('Run a search first')->end()
                        ->scalarNode('more')->defaultValue('More filters')->end()
                        ->scalarNode('close')->defaultValue('Close')->end()
                        ->scalarNode('chip_clear')->defaultValue('remove filter')->end()
                        ->scalarNode('clear_all')->defaultValue('Clear all')->end()
                        ->scalarNode('range_from')->defaultValue('from')->end()
                        ->scalarNode('range_to')->defaultValue('to')->end()
                    ->end()
                ->end()

                /*
                 * The host application's date picker, if it has one: the class
                 * its script binds on a date box, and the class of the calendar
                 * button beside it (a direct child of the .input-group). The
                 * light theme's date ranges carry them; empty, they stay plain
                 * boxes with the format as placeholder.
                 */
                ->arrayNode('date_picker')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('input_class')->defaultValue('')->end()
                        ->scalarNode('button_class')->defaultValue('')->end()
                    ->end()
                ->end()

                ->scalarNode('theme')
                    ->defaultValue('@MartCodeAdvancedSearch/themes/default.html.twig')
                    ->info('Twig template holding the field blocks. Blocks an application does not define fall back to the bundle theme.')
                ->end()

                ->arrayNode('layout')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('columns')->min(1)->max(6)->defaultValue(4)->end()
                        ->integerNode('initially_visible')
                            ->min(0)
                            ->defaultValue(4)
                            ->info('Fields shown before the panel is expanded. A field carrying a submitted value is always shown.')
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('text')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('strategy')->values(['like', 'collation', 'fulltext'])->defaultValue('like')->end()
                        ->enumNode('folding')->values(['none', 'tr'])->defaultValue('tr')
                            ->info('Turkish folding generates the accent and case variants the LIKE strategy needs.')
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('sorting')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('default_direction')
                            ->addDefaultsIfNotSet()
                            ->info('Direction applied the first time a column header is clicked. Text reads forwards, dates and numbers read backwards.')
                            ->children()
                                ->enumNode('text')->values(['asc', 'desc'])->defaultValue('asc')->end()
                                ->enumNode('choice')->values(['asc', 'desc'])->defaultValue('asc')->end()
                                ->enumNode('date')->values(['asc', 'desc'])->defaultValue('desc')->end()
                                ->enumNode('number')->values(['asc', 'desc'])->defaultValue('desc')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('state')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // 'doctrine' arrives with saved searches. Offering a
                        // value with no implementation behind it is the exact
                        // failure this tree is strict about.
                        ->enumNode('store')->values(['session', 'stateless'])->defaultValue('session')->end()
                        ->integerNode('ttl')->min(0)->defaultValue(3600)->end()
                        ->scalarNode('token_param')->defaultValue('search_query')->cannotBeEmpty()->end()
                    ->end()
                ->end()

                /*
                 * Saved searches need a table. The install command creates the
                 * default one; an application that already keeps searches
                 * somewhere sets `store` to its own service and never uses it.
                 */
                ->arrayNode('saved_searches')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('store')
                            ->defaultNull()
                            ->info('Service id of a SavedSearchStoreInterface. Null uses the bundle table.')
                        ->end()
                        ->scalarNode('table')
                            ->defaultNull()
                            ->info('Defaults to {prefix}_saved_search.')
                        ->end()
                        ->scalarNode('write_guard')
                            ->defaultNull()
                            ->info('Service id of a WriteGuardInterface. Without one, saving and deleting are refused.')
                        ->end()
                        ->scalarNode('viewer_provider')
                            ->defaultNull()
                            ->info('Service id of a ViewerProviderInterface. Null means saved searches are shared.')
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('tenant')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('provider')->defaultNull()
                            ->info('Service id implementing TenantProviderInterface. Required when enabled.')
                        ->end()
                        ->scalarNode('column')->defaultValue('company_id')->cannotBeEmpty()->end()
                        ->booleanNode('propagate_to_joins')
                            ->defaultTrue()
                            ->info('Adds the tenant predicate to every joined table. In the engine being replaced this was written by hand in each declaration and was therefore forgettable.')
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $v): bool => $v['enabled'] && ($v['provider'] === null || $v['provider'] === ''))
                        ->thenInvalid('tenant.provider is required when tenant isolation is enabled.')
                    ->end()
                ->end()

                ->arrayNode('fanout')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('on_aggregate')
                            ->values(['throw', 'distinct', 'ignore'])
                            ->defaultValue('throw')
                            ->info('What to do when an aggregate runs over a one-to-many join. Silent inflation is the failure mode being designed out.')
                        ->end()
                    ->end()
                ->end()

                ->scalarNode('translation_domain')
                    ->defaultFalse()
                    ->info('false keeps labels verbatim. Set a domain once the host application runs translations.')
                ->end()
            ->end();

        return $tree;
    }
}
