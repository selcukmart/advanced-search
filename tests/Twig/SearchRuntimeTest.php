<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Twig;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Twig\SearchExtension;
use MartCode\AdvancedSearch\Twig\SearchRuntime;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\SearchView;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * No PHP class in this bundle emits HTML. Every assertion here goes through a
 * Twig block, which is what lets an application restyle the panel by
 * overriding a block instead of patching the renderer.
 */
final class SearchRuntimeTest extends TestCase
{
    /** @param array<string, string> $overrides extra in-memory templates */
    private function twig(array $overrides = [], string $theme = SearchRuntime::DEFAULT_THEME, int $columns = 4): Environment
    {
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 2) . '/Resources/views', 'MartCodeAdvancedSearch');

        $twig = new Environment(new ChainLoader([new ArrayLoader($overrides), $files]));
        $twig->addExtension(new SearchExtension());

        $runtime = new SearchRuntime($twig, $theme, $columns);
        $twig->addRuntimeLoader(new class($runtime) implements RuntimeLoaderInterface {
            public function __construct(private readonly SearchRuntime $runtime)
            {
            }

            public function load(string $class): ?object
            {
                return $class === SearchRuntime::class ? $this->runtime : null;
            }
        });

        return $twig;
    }

    private function schema(): SearchSchema
    {
        return (new SearchSchemaBuilder('s', TypeRegistry::withDefaults()))
            ->from('t')
            ->add('ad', TextType::class, ['column' => 't.ad', 'label' => 'Ad', 'orderable' => true])
            ->add('durum', ChoiceType::class, ['column' => 't.durum', 'choices' => [0 => 'Hayır', 1 => 'Evet']])
            ->add('tespit', DateRangeType::class, ['column' => 't.tespit'])
            ->build();
    }

    private function view(array $query): SearchView
    {
        $schema = $this->schema();
        $request = Request::create('/admin/x', 'GET', $query);

        return (new ViewFactory(10))->create(
            $schema,
            (new CriteriaFactory())->fromRequest($schema, $request),
            $request
        );
    }

    private function render(array $query = [], array $overrides = [], string $theme = SearchRuntime::DEFAULT_THEME): string
    {
        $twig = $this->twig($overrides + ['page' => '{{ search_start(search) }}{{ search_widget(search) }}{{ search_end(search) }}'], $theme);

        return $twig->render('page', ['search' => $this->view($query)]);
    }

    // ------------------------------------------------------------- fields

    public function testTextFieldKeepsItsValue(): void
    {
        $html = $this->render(['s' => ['ad' => 'ahmet']]);

        self::assertStringContainsString('name="s[ad]"', $html);
        self::assertStringContainsString('value="ahmet"', $html);
    }

    public function testChoiceMarksItsSelection(): void
    {
        $html = $this->render(['s' => ['durum' => '0']]);

        self::assertStringContainsString('<option value="0" selected>Hayır</option>', $html);
        self::assertStringContainsString('<option value="1">Evet</option>', $html);
    }

    public function testDateRangeRendersTwoBoxes(): void
    {
        $html = $this->render(['s' => ['tespit' => ['from' => '01.03.2026', 'to' => '']]]);

        self::assertStringContainsString('name="s[tespit][from]"', $html);
        self::assertStringContainsString('name="s[tespit][to]"', $html);
        self::assertStringContainsString('value="01.03.2026"', $html);
    }

    public function testOrderableLabelCarriesTheSortLink(): void
    {
        // Sorting lives where the operator already looks, not in a separate
        // control beside it.
        $html = $this->render();

        self::assertStringContainsString('class="mas-sort"', $html);
        self::assertStringContainsString('sort=ad', $html);
    }

    public function testRejectedInputIsShownNotSwallowed(): void
    {
        $html = $this->render(['s' => ['tespit' => ['from' => 'dün', 'to' => '']]]);

        self::assertStringContainsString('mas-rejected', $html);
    }

    // ----------------------------------------------------------- theme

    public function testAnApplicationCanOverrideOneBlockAndInheritTheRest(): void
    {
        $theme = <<<'TWIG'
            {% block search_field_text %}<div class="benim-alanim">{{ field.label }}</div>{% endblock %}
            TWIG;

        $html = $this->render(overrides: ['tema' => $theme], theme: 'tema');

        self::assertStringContainsString('benim-alanim', $html);
        // The choice block was not overridden and still comes from the bundle.
        self::assertStringContainsString('<select', $html);
    }

    public function testUnknownBlockPrefixDegradesToTextInsteadOfVanishing(): void
    {
        // A field that silently fails to appear is the failure this bundle
        // exists to remove, so degrading beats disappearing.
        $twig = $this->twig(['page' => '{{ search_field(field) }}']);

        $field = new \MartCode\AdvancedSearch\View\SearchFieldView(
            name: 'x',
            label: 'X',
            prefix: 'mas',
            blockPrefix: 'boyle_bir_tip_yok',
            inputName: 's[x]',
        );

        self::assertStringContainsString('name="s[x]"', $twig->render('page', ['field' => $field]));
    }

    public function testColumnCountComesFromConfiguration(): void
    {
        $twig = $this->twig(['page' => '{{ search_widget(search) }}'], columns: 3);

        // Four columns is the default and matches the admin skin this was
        // first built against; the knob still has to work.
        self::assertStringContainsString('col-sm-4', $twig->render('page', ['search' => $this->view([])]));
    }

    public function testAnIncompleteThemeStillWorksThroughTheFallback(): void
    {
        // A theme that defines nothing is not an error: every block falls back
        // to the bundle's own. This is why overriding two blocks is normal.
        $html = $this->render(overrides: ['bos' => '{% block hicbirsey %}{% endblock %}'], theme: 'bos');

        self::assertStringContainsString('<form', $html);
        self::assertStringContainsString('<select', $html);
    }

    public function testABlockMissingEverywhereIsReportedNotIgnored(): void
    {
        // Shadowing the bundle theme removes the fallback, which is the only
        // way a block can genuinely be absent. Rendering nothing and saying
        // nothing would be the failure mode this bundle exists to remove.
        $twig = $this->twig([
            SearchRuntime::DEFAULT_THEME => '{% block hicbirsey %}{% endblock %}',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/search_start/');

        (new SearchRuntime($twig))->start($this->view([]));
    }

    // --------------------------------------------------------- escaping

    public function testSubmittedValuesAreEscaped(): void
    {
        $html = $this->render(['s' => ['ad' => '"><script>alert(1)</script>']]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
