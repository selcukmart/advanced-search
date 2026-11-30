<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Twig;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Twig\SearchExtension;
use MartCode\AdvancedSearch\Twig\SearchRuntime;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\NumberRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\SearchView;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * The Tailwind theme is the default panel without Bootstrap, Metronic or jQuery. It must keep every script hook,
 * every prefixed name and the rule that an active filter is never hidden, and it must not lean on a host skin.
 */
final class TailwindThemeTest extends TestCase
{
    private SearchRuntime $runtime;

    protected function setUp(): void
    {
        $this->runtime = $this->runtime(SearchRuntime::TAILWIND_THEME);
    }

    private function runtime(string $theme, int $columns = 4): SearchRuntime
    {
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 2) . '/Resources/views', 'MartCodeAdvancedSearch');
        $twig = new Environment($files, ['strict_variables' => true]);
        $twig->addExtension(new SearchExtension());
        $runtime = new SearchRuntime($twig, $theme, $columns, [], ['input_class' => 'host-date', 'button_class' => '']);
        $twig->addRuntimeLoader(new class ($runtime) implements RuntimeLoaderInterface {
            public function __construct(private readonly SearchRuntime $runtime)
            {
            }

            public function load(string $class): ?object
            {
                return $class === SearchRuntime::class ? $this->runtime : null;
            }
        });

        return $runtime;
    }

    private function view(array $query = [], string $prefix = 'mas'): SearchView
    {
        $schema = (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create('orders', new class implements SearchSchemaInterface {
            public function build(SearchSchemaBuilder $b): void
            {
                $b->from('orders', 'o')
                    ->add('customer', TextType::class, ['column' => 'o.customer_name', 'label' => 'Customer', 'orderable' => true])
                    ->add('region', ChoiceType::class, ['column' => 'o.region_id', 'label' => 'Region', 'choices' => [1 => 'North', 2 => 'South']])
                    ->add('branch', ChoiceType::class, [
                        'column' => 'o.branch_id',
                        'label' => 'Branch',
                        'choices' => [10 => 'Harbour', 20 => 'Hill'],
                        'depends_on' => 'region',
                        'choice_parents' => [10 => 1, 20 => 2],
                    ])
                    ->add('status', ChoiceType::class, ['column' => 'o.status', 'label' => 'Status', 'choices' => ['open' => 'Open', 'paid' => 'Paid'], 'groupable' => true])
                    ->add('placed', DateRangeType::class, ['column' => 'o.placed_at', 'label' => 'Placed'])
                    ->add('total', NumberRangeType::class, ['column' => 'o.total', 'label' => 'Total']);
            }
        });
        $request = Request::create('/orders', 'GET', $query);
        $request->attributes->set('_route', 'order_list');

        return (new ViewFactory(4, 'search_query', $prefix))->create($schema, (new CriteriaFactory())->fromRequest($schema, $request), $request);
    }

    private function render(SearchView $view, ?SearchRuntime $runtime = null, array $options = []): string
    {
        $runtime ??= $this->runtime;

        return $runtime->start($view, $options) . $runtime->widget($view) . $runtime->end($view);
    }

    public function testItIsAvailableByShortNameAndRendersTheSameAsConfigured(): void
    {
        $view = $this->view();
        $byName = $this->render($view, $this->runtime(SearchRuntime::DEFAULT_THEME), ['theme' => 'tailwind']);

        self::assertSame($this->render($view), $byName);
        self::assertStringContainsString('data-mcas-tailwind', $byName);
    }

    public function testNoBootstrapOrMetronicClassesAndNoInlineStyles(): void
    {
        $html = $this->render($this->view());

        foreach (['portlet', 'col-sm-', 'col-md-', 'form-control', 'btn ', 'btn-', 'input-small', 'dropdown-toggle', 'fa fa-', 'page-header'] as $foreign) {
            self::assertStringNotContainsString($foreign, $html, $foreign . ' belongs to a host skin');
        }
        self::assertStringNotContainsString('style="', $html);
        self::assertStringNotContainsString('data-toggle=', $html, 'No Bootstrap JavaScript');
    }

    public function testEveryScriptHookIsKept(): void
    {
        $html = $this->render($this->view());

        foreach (['data-mcas-panel', 'data-mcas-prefix="mas"', 'data-mcas-scope=', 'data-mcas-form', 'data-mcas-fields',
                     'data-mcas-chooser', 'data-mcas-toggle="customer"', 'data-mcas-column="total"', 'data-mcas-actions',
                     'data-mcas-submit', 'data-mcas-reset', 'data-mcas-field="branch"', 'data-mcas-depends-on="region"',
                     'data-mcas-parent-region="1"', 'data-mcas-grouping="status"', 'data-mcas-range', 'data-mcas-date'] as $hook) {
            self::assertStringContainsString($hook, $html);
        }
    }

    public function testThePrefixReachesClassesAndIdsAndTheOldOneLeavesNoTrace(): void
    {
        $html = $this->render($this->view([], 'shop'));

        self::assertStringContainsString('id="shop-form"', $html);
        self::assertStringContainsString('id="shop-col-customer"', $html);
        self::assertStringContainsString('shop-panel-tailwind', $html);
        self::assertStringNotContainsString('mas-', $html);
    }

    public function testThePanelStartsFoldedAndOpensWhenASearchIsInEffect(): void
    {
        $idle = $this->render($this->view());
        self::assertMatchesRegularExpression('/aria-expanded="false"\s+aria-controls="mas-body-[^"]+"\s+data-mcas-collapse-toggle/', $idle);
        self::assertMatchesRegularExpression('/data-mcas-body\s+hidden>/', $idle);

        $active = $this->render($this->view(['s' => ['customer' => 'acme']]));
        self::assertStringContainsString('aria-expanded="true"', $active);
        self::assertDoesNotMatchRegularExpression('/data-mcas-body\s+hidden>/', $active);
    }

    public function testAFieldCarryingAValueIsLockedOpenAndHiddenFieldsUseTheAttributeOnly(): void
    {
        $html = $this->render($this->view(['s' => ['total' => ['from' => '100']]]));

        self::assertMatchesRegularExpression('/data-mcas-column="total"\s+data-mcas-locked/', $html);
        // Fields past `initially_visible` are hidden with the attribute; their column carries no display utility
        // that would win over it.
        self::assertMatchesRegularExpression('/data-mcas-column="placed"\s+hidden>/', $html);
        self::assertMatchesRegularExpression('/class="mas-column mas-column-[a-z_]+"/', $html);
    }

    public function testTheGridColumnsAreWrittenOutSoTailwindCanFindThem(): void
    {
        self::assertStringContainsString('lg:grid-cols-4', $this->render($this->view()));
        self::assertStringContainsString('lg:grid-cols-3', $this->render($this->view(), $this->runtime(SearchRuntime::TAILWIND_THEME, 3)));

        // Every class the theme can print must appear literally in the template, or a Tailwind build drops it.
        $template = (string) file_get_contents(\dirname(__DIR__, 2) . '/Resources/views/themes/tailwind.html.twig');
        foreach (range(1, 6) as $n) {
            self::assertStringContainsString("'lg:grid-cols-$n'", $template);
        }
    }

    public function testDatesTakeTheHostPickerAndAReadableFormat(): void
    {
        $html = $this->render($this->view());

        self::assertSame(2, substr_count($html, ' host-date"'), 'Both dates carry the host picker class');
        self::assertStringContainsString('placeholder="dd.mm.yyyy"', $html);
        self::assertStringContainsString('aria-label="Placed: from"', $html);
        self::assertStringContainsString('aria-label="Total: to"', $html);
    }

    public function testTheSortableLabelIsALink(): void
    {
        $html = $this->render($this->view());

        self::assertMatchesRegularExpression('/<label class="mas-label[^"]*" for="mas-customer">\s*<a href="[^"]+"\s+class="mas-sort/', $html);
    }

    public function testCopyAndSaveAppearOnlyWithAnEndpointAndAreDisabledUntilThereIsASearch(): void
    {
        $plain = $this->render($this->view());
        self::assertStringNotContainsString('data-mcas-keep', $plain, 'No endpoint, no buttons');

        $base = $this->view();
        $wired = new SearchView(
            schemaId: $base->schemaId,
            prefix: $base->prefix,
            scope: $base->scope,
            action: $base->action,
            fields: $base->fields,
            active: false,
            resetUrl: $base->resetUrl,
            saveUrl: '/_search/save',
        );
        $html = $this->render($wired);

        self::assertStringContainsString('data-mcas-save-url="/_search/save"', $html);
        self::assertStringContainsString('data-mcas-prompt="Name:"', $html);
        self::assertStringContainsString('data-mcas-copied="Copied"', $html);
        self::assertMatchesRegularExpression('/data-mcas-keep[^>]*disabled title="Run a search first"/', $html);
    }

    public function testOutputIsEscaped(): void
    {
        $html = $this->render($this->view(['s' => ['customer' => '"><script>alert(1)</script>']]));

        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
    }
}
