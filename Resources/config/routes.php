<?php

declare(strict_types=1);

use MartCode\AdvancedSearch\Controller\SavedSearchController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Opt-in. An application that wants saved searches writable from the screen
 * imports this in its own routing:
 *
 *     martcode_advanced_search:
 *         resource: '@MartCodeAdvancedSearchBundle/Resources/config/routes.php'
 *         prefix: /admin
 *
 * Nothing here works until a WriteGuardInterface is configured. The default
 * refuses, because an endpoint whose unconfigured state is "open" is an
 * endpoint that ships holes into every project that installs it.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('martcode_advanced_search_save', '/_search/saved/save')
        ->controller([SavedSearchController::class, 'save'])
        ->methods(['POST']);

    $routes->add('martcode_advanced_search_delete', '/_search/saved/delete')
        ->controller([SavedSearchController::class, 'delete'])
        ->methods(['POST']);
};
