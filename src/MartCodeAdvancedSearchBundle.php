<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch;

use MartCode\AdvancedSearch\DependencyInjection\MartCodeAdvancedSearchExtension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Declarative advanced search for Symfony.
 *
 * The bundle knows nothing about the application that installs it. Tenant
 * awareness arrives through {@see Tenant\TenantProviderInterface}; everything
 * else is declared per screen in a search schema.
 */
final class MartCodeAdvancedSearchBundle extends Bundle
{
    private ?MartCodeAdvancedSearchExtension $searchExtension = null;

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * Declared rather than derived.
     *
     * Symfony would infer "mart_code_advanced_search" from the class name and
     * refuse to boot when the extension answers to "martcode_advanced_search".
     * The configuration key is part of the public surface, so the class name
     * bends to it rather than the other way round.
     */
    public function getContainerExtension(): ?ExtensionInterface
    {
        return $this->searchExtension ??= new MartCodeAdvancedSearchExtension();
    }
}
