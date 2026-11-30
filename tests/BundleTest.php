<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests;

use MartCode\AdvancedSearch\DependencyInjection\MartCodeAdvancedSearchExtension;
use MartCode\AdvancedSearch\MartCodeAdvancedSearchBundle;
use PHPUnit\Framework\TestCase;

/**
 * The extension tests build the Extension directly and therefore never touch
 * the Bundle class. That gap let a real defect ship: Symfony derives the
 * expected configuration key from the bundle class name, so an application
 * installing 0.6.0 could not boot at all.
 */
final class BundleTest extends TestCase
{
    public function testBundleHandsBackItsOwnExtension(): void
    {
        $extension = (new MartCodeAdvancedSearchBundle())->getContainerExtension();

        self::assertInstanceOf(MartCodeAdvancedSearchExtension::class, $extension);
    }

    public function testConfigurationKeySurvivesTheClassName(): void
    {
        // Symfony would infer "mart_code_advanced_search" and refuse to boot.
        self::assertSame(
            'martcode_advanced_search',
            (new MartCodeAdvancedSearchBundle())->getContainerExtension()?->getAlias()
        );
    }

    public function testExtensionIsBuiltOnce(): void
    {
        $bundle = new MartCodeAdvancedSearchBundle();

        self::assertSame($bundle->getContainerExtension(), $bundle->getContainerExtension());
    }

    public function testTemplatesResolveFromTheBundlePath(): void
    {
        // @MartCodeAdvancedSearch/themes/default.html.twig has to exist under
        // the path the bundle reports, or every theme block goes missing.
        self::assertFileExists(
            (new MartCodeAdvancedSearchBundle())->getPath() . '/Resources/views/themes/default.html.twig'
        );
    }
}
