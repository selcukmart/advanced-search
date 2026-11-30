<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\DependencyInjection;

use MartCode\AdvancedSearch\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * The tree must fail loudly. The engine this bundle replaces accepted field
 * types it had no implementation for and skipped them in silence; those fields
 * never rendered and the omission went unnoticed for years.
 */
final class ConfigurationTest extends TestCase
{
    /**
     * @param array<array-key, mixed> $configs
     *
     * @return array<string, mixed>
     */
    private function process(array $configs): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$configs]);
    }

    public function testDefaultsAreUsable(): void
    {
        $config = $this->process([]);

        self::assertSame(4, $config['layout']['columns']);
        self::assertSame('like', $config['text']['strategy']);
        self::assertSame('tr', $config['text']['folding']);
        self::assertSame('session', $config['state']['store']);
        self::assertSame('search_query', $config['state']['token_param']);
        self::assertFalse($config['tenant']['enabled']);
        self::assertFalse($config['translation_domain']);
    }

    public function testLabelsDefaultToEnglishAndEveryThemeStringIsConfigurable(): void
    {
        $labels = $this->process([])['labels'];

        self::assertSame('Advanced search', $labels['title']);
        self::assertSame('Search', $labels['submit']);
        self::assertSame('More filters', $labels['more']);

        // Every label a bundled theme prints can be set here, so a host never
        // has to override a block just to translate a word.
        foreach (['title', 'fields', 'submit', 'reset', 'grouping', 'searches', 'groupings', 'copy', 'copied', 'save',
                     'prompt', 'nothing_yet', 'more', 'close', 'chip_clear', 'clear_all', 'range_from', 'range_to'] as $key) {
            self::assertArrayHasKey($key, $labels);
        }

        $turkish = $this->process(['labels' => ['title' => 'Gelişmiş Arama', 'more' => 'Daha fazla filtre']])['labels'];
        self::assertSame('Gelişmiş Arama', $turkish['title']);
        self::assertSame('Daha fazla filtre', $turkish['more']);
        self::assertSame('Search', $turkish['submit'], 'Keys not set keep their default');
    }

    public function testEveryLabelUsedByABundledThemeIsDeclared(): void
    {
        $declared = array_keys($this->process([])['labels']);
        $used = [];
        foreach (glob(\dirname(__DIR__, 2) . '/Resources/views/themes/*.html.twig') as $theme) {
            preg_match_all('/labels\.([a-z_]+)/', (string) file_get_contents($theme), $m);
            $used = array_merge($used, $m[1]);
        }

        self::assertSame([], array_values(array_diff(array_unique($used), $declared)), 'A theme prints a label the configuration cannot set');
    }

    public function testUnknownKeyIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['whatever' => true]);
    }

    public function testUnknownEnumValueIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['text' => ['strategy' => 'regex']]);
    }

    public function testSortDirectionDefaultsDifferPerType(): void
    {
        // Text reads forwards, dates and numbers read backwards. The replaced
        // engine used asc everywhere, which is wrong for the last two.
        $direction = $this->process([])['sorting']['default_direction'];

        self::assertSame('asc', $direction['text']);
        self::assertSame('asc', $direction['choice']);
        self::assertSame('desc', $direction['date']);
        self::assertSame('desc', $direction['number']);
    }

    public function testSavedSearchesWorkWithoutAnyFurtherConfiguration(): void
    {
        // Turning them on used to demand an entity class. There is a default
        // store now, so demanding one would only make the bundle harder to
        // install for no gain.
        $config = $this->process(['saved_searches' => ['enabled' => true]]);

        self::assertTrue($config['saved_searches']['enabled']);
        self::assertNull($config['saved_searches']['store']);
    }

    public function testAnApplicationCanPointSavedSearchesAtItsOwnStore(): void
    {
        // The first application to install this already had years of saved
        // searches in a table of its own shape; two stores would have been the
        // debt this was meant to avoid.
        $config = $this->process([
            'saved_searches' => ['enabled' => true, 'store' => 'app.search_links_store'],
        ]);

        self::assertSame('app.search_links_store', $config['saved_searches']['store']);
    }

    public function testTenantIsolationNeedsAProvider(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['tenant' => ['enabled' => true]]);
    }

    public function testTenantPropagatesToJoinsByDefault(): void
    {
        // Hand-written per declaration in the old engine, therefore
        // forgettable. Here it is on unless switched off.
        self::assertTrue($this->process([])['tenant']['propagate_to_joins']);
    }

    public function testFanoutThrowsByDefault(): void
    {
        self::assertSame('throw', $this->process([])['fanout']['on_aggregate']);
    }
}
