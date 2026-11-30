<?php

declare(strict_types=1);

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Query\DbalQueryAdapter;
use MartCode\AdvancedSearch\Query\FanoutGuard;
use MartCode\AdvancedSearch\Query\JoinResolver;
use MartCode\AdvancedSearch\Query\PredicateCompiler;
use MartCode\AdvancedSearch\Http\SearchFactory;
use MartCode\AdvancedSearch\Http\SearchValueResolver;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\StatelessStore;
use MartCode\AdvancedSearch\State\TokenGenerator;
use MartCode\AdvancedSearch\Schema\SearchSchemaRegistry;
use MartCode\AdvancedSearch\Tenant\NullTenantProvider;
use MartCode\AdvancedSearch\Twig\SearchExtension;
use MartCode\AdvancedSearch\Twig\SearchRuntime;
use MartCode\AdvancedSearch\Command\InstallCommand;
use MartCode\AdvancedSearch\Controller\SavedSearchController;
use MartCode\AdvancedSearch\Http\CsrfWriteGuard;
use MartCode\AdvancedSearch\Http\DenyAllWriteGuard;
use MartCode\AdvancedSearch\Http\SavedSearchWriter;
use MartCode\AdvancedSearch\Http\WriteGuardInterface;
use MartCode\AdvancedSearch\SavedSearch\DbalSavedSearchStore;
use MartCode\AdvancedSearch\SavedSearch\SavedSearchStoreInterface;
use MartCode\AdvancedSearch\State\NullViewerProvider;
use MartCode\AdvancedSearch\State\ViewerProviderInterface;
use MartCode\AdvancedSearch\View\ViewFactory;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\NumberRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use MartCode\AdvancedSearch\Http\HybridTokenStorage;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // -------------------------------------------------------------- tenant
    $services->set(NullTenantProvider::class);
    $services->alias(TenantProviderInterface::class, NullTenantProvider::class);

    // --------------------------------------------------------------- types
    foreach ([TextType::class, ChoiceType::class, DateRangeType::class, NumberRangeType::class] as $type) {
        $services->set($type)->tag('martcode_advanced_search.type');
    }

    $services->set(TypeRegistry::class)
        ->args([tagged_iterator('martcode_advanced_search.type')]);

    // -------------------------------------------------------------- criteria
    $services->set(CriteriaFactory::class)->public();

    // ----------------------------------------------------------------- query
    $services->set(JoinResolver::class);

    $services->set(FanoutGuard::class)
        ->args(['%martcode_advanced_search.fanout.on_aggregate%']);

    /*
     * Custom predicates arrive as a locator keyed by service id. The schema
     * names the id; input never does. That is the whole difference from an
     * engine that took a base64 segment out of an input name and called it.
     */
    $services->set(PredicateCompiler::class)
        ->args([
            tagged_locator('martcode_advanced_search.predicate'),
            '%martcode_advanced_search.text.strategy%',
            '%martcode_advanced_search.text.folding%',
        ]);

    $services->set(DbalQueryAdapter::class)
        ->args([
            service(JoinResolver::class),
            service(PredicateCompiler::class),
            service(FanoutGuard::class),
            service(TenantProviderInterface::class),
            '%martcode_advanced_search.tenant.enabled%',
            '%martcode_advanced_search.tenant.column%',
            '%martcode_advanced_search.tenant.propagate_to_joins%',
        ])
        ->public();

    // ----------------------------------------------------------------- state
    $services->set(TokenGenerator::class);

    $services->set(SessionStore::class)
        ->args([
            service('request_stack'),
            service(TokenGenerator::class),
            '%martcode_advanced_search.state.ttl%',
            service(TenantProviderInterface::class),
        ])
        ->arg('$tenantEnabled', '%martcode_advanced_search.tenant.enabled%');

    $services->set(StatelessStore::class);

    // Aliased by the extension according to state.store.
    $services->alias(SearchStateStoreInterface::class, SessionStore::class);

    // ------------------------------------------------------------------ http
    $services->set(SearchFactory::class)
        ->args([
            service(SearchSchemaRegistry::class),
            service(CriteriaFactory::class),
            service(SearchStateStoreInterface::class),
            service(DbalQueryAdapter::class),
            service(ViewFactory::class),
            '%martcode_advanced_search.state.token_param%',
            service(SavedSearchStoreInterface::class)->nullOnInvalid(),
            service(ViewerProviderInterface::class)->nullOnInvalid(),
        ])
        ->public();

    $services->set(SearchValueResolver::class)
        ->args([service(SearchFactory::class)])
        ->tag('controller.argument_value_resolver', ['priority' => 110]);

    // ------------------------------------------------------------------ view
    $services->set(ViewFactory::class)
        ->args([
            '%martcode_advanced_search.layout.initially_visible%',
            '%martcode_advanced_search.state.token_param%',
            '%martcode_advanced_search.prefix%',
            service(SavedSearchStoreInterface::class)->nullOnInvalid(),
            service(ViewerProviderInterface::class)->nullOnInvalid(),
            service('router')->nullOnInvalid(),
            service(WriteGuardInterface::class)->nullOnInvalid(),
        ])
        ->public();

    $services->set(SearchExtension::class)->tag('twig.extension');

    // A runtime, not an extension body: a page that renders no search panel
    // never instantiates it.
    $services->set(SearchRuntime::class)
        ->args([
            service('twig'),
            '%martcode_advanced_search.theme%',
            '%martcode_advanced_search.layout.columns%',
            [
                'title' => '%martcode_advanced_search.labels.title%',
                'fields' => '%martcode_advanced_search.labels.fields%',
                'submit' => '%martcode_advanced_search.labels.submit%',
                'reset' => '%martcode_advanced_search.labels.reset%',
                'grouping' => '%martcode_advanced_search.labels.grouping%',
                'searches' => '%martcode_advanced_search.labels.searches%',
                'groupings' => '%martcode_advanced_search.labels.groupings%',
                'copy' => '%martcode_advanced_search.labels.copy%',
                'copied' => '%martcode_advanced_search.labels.copied%',
                'save' => '%martcode_advanced_search.labels.save%',
                'prompt' => '%martcode_advanced_search.labels.prompt%',
                'nothing_yet' => '%martcode_advanced_search.labels.nothing_yet%',
                'more' => '%martcode_advanced_search.labels.more%',
                'close' => '%martcode_advanced_search.labels.close%',
                'chip_clear' => '%martcode_advanced_search.labels.chip_clear%',
                'clear_all' => '%martcode_advanced_search.labels.clear_all%',
                'range_from' => '%martcode_advanced_search.labels.range_from%',
                'range_to' => '%martcode_advanced_search.labels.range_to%',
            ],
            [
                'input_class' => '%martcode_advanced_search.date_picker.input_class%',
                'button_class' => '%martcode_advanced_search.date_picker.button_class%',
            ],
        ])
        ->tag('twig.runtime');

    // ------------------------------------------------------- saved searches
    /*
     * The store is only wired when saved searches are switched on. An
     * application that keeps searches somewhere already points
     * saved_searches.store at its own service and this table is never made.
     */
    $services->set(DbalSavedSearchStore::class)
        ->args([
            service('doctrine.dbal.default_connection')->nullOnInvalid(),
            '%martcode_advanced_search.saved_searches.table%',
        ])
        ->public();

    $services->alias(SavedSearchStoreInterface::class, DbalSavedSearchStore::class)->public();

    /*
     * Null by default: saved searches are shared by everyone who can reach the
     * screen, which is honest for an application with no user concept.
     */
    $services->set(NullViewerProvider::class);
    $services->alias(ViewerProviderInterface::class, NullViewerProvider::class)->public();

    /*
     * Writing is refused until the application says how it checks. A firewall
     * is not that check: forgery works precisely because the victim's browser
     * attaches their session to a request they never made.
     */
    $services->set('martcode_advanced_search.csrf.token_manager', CsrfTokenManager::class)
        ->args([
            inline_service(UriSafeTokenGenerator::class),
            inline_service(HybridTokenStorage::class)->args([service('request_stack')]),
        ]);

    /*
     * Its own token manager on session storage, so nothing has to be switched
     * on in the host's framework configuration: install, import the routes,
     * writing is protected.
     */
    $services->set(CsrfWriteGuard::class)
        ->args([service('martcode_advanced_search.csrf.token_manager'), '%martcode_advanced_search.prefix%']);

    $services->set(DenyAllWriteGuard::class);

    $services->alias(WriteGuardInterface::class, CsrfWriteGuard::class)->public();

    $services->set(SavedSearchWriter::class)
        ->args([
            service(SearchStateStoreInterface::class),
            service(SavedSearchStoreInterface::class)->nullOnInvalid(),
            service(ViewerProviderInterface::class)->nullOnInvalid(),
        ]);

    $services->set(SavedSearchController::class)
        ->args([service(SavedSearchWriter::class), service(WriteGuardInterface::class)])
        ->public()
        ->tag('controller.service_arguments');

    $services->set(InstallCommand::class)
        ->args([service(DbalSavedSearchStore::class)->nullOnInvalid()])
        ->tag('console.command');

    // ------------------------------------------------------------- schemas
    $services->set(SearchSchemaFactory::class)
        ->args([service(TypeRegistry::class)]);

    /*
     * A locator, not an iterator: schemas are built on demand. A screen's
     * choice lists may hit the database, and paying for every schema on every
     * request would be the kind of cost nobody notices until it is large.
     */
    $services->set(SearchSchemaRegistry::class)
        ->args([
            tagged_locator('martcode_advanced_search.schema'),
            service(SearchSchemaFactory::class),
        ])
        ->public();
};
