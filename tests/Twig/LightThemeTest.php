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
 * The light theme is a list page's search bar, chosen per page at search_start. Without the option nothing may
 * change; with it, the bar keeps the script hooks and never hides a field that carries a value.
 */
final class LightThemeTest extends TestCase
{
    private SearchRuntime $runtime;

    protected function setUp(): void
    {
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 2) . '/Resources/views', 'MartCodeAdvancedSearch');
        $twig = new Environment($files);
        $twig->addExtension(new SearchExtension());
        $this->runtime = new SearchRuntime($twig, SearchRuntime::DEFAULT_THEME, 4, [], ['input_class' => 'host-date', 'button_class' => 'host-date-btn']);
        $twig->addRuntimeLoader(new class ($this->runtime) implements RuntimeLoaderInterface {
            public function __construct(private readonly SearchRuntime $runtime)
            {
            }

            public function load(string $class): ?object
            {
                return $class === SearchRuntime::class ? $this->runtime : null;
            }
        });
    }

    /** Five fields, four shown first: the fifth waits behind "More filters" unless it carries a value. */
    private function view(array $query = []): SearchView
    {
        $schema = (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create('exams', new class implements SearchSchemaInterface {
            public function build(SearchSchemaBuilder $b): void
            {
                $b->from('omr_exams', 'e')
                    ->add('ad', TextType::class, ['column' => 'e.name', 'label' => 'Sınav'])
                    ->add('tur', ChoiceType::class, ['column' => 'e.type', 'label' => 'Tür', 'choices' => ['TYT' => 'TYT', 'AYT' => 'AYT']])
                    ->add('donem', ChoiceType::class, ['column' => 'e.year', 'label' => 'Dönem', 'choices' => ['2026' => '2026-2027']])
                    ->add('durum', ChoiceType::class, ['column' => 'e.status', 'label' => 'Durum', 'choices' => ['yayinda' => 'Yayında']])
                    ->add('tarih', DateRangeType::class, ['column' => 'e.exam_date', 'label' => 'Tarih']);
            }
        });
        $request = Request::create('/admin/exams', 'GET', $query);
        $request->attributes->set('_route', 'admin_exam_list');

        return (new ViewFactory(4, 'search_query', 'mas'))->create($schema, (new CriteriaFactory())->fromRequest($schema, $request), $request);
    }

    private function render(SearchView $view, array $options = []): string
    {
        return $this->runtime->start($view, $options) . $this->runtime->widget($view) . $this->runtime->end($view);
    }

    public function testWithoutTheOptionTheConfiguredThemeRendersAsBefore(): void
    {
        $view = $this->view();

        $html = $this->render($view);

        self::assertStringContainsString('portlet', $html);
        self::assertStringContainsString('data-mcas-toggle="ad"', $html, 'The default theme has the field chooser');
        self::assertSame($html, $this->render($view, ['theme' => 'default']), 'The short name "default" renders the same');
    }

    public function testTheLightThemeIsOneBarWithTheRestBehindMoreFilters(): void
    {
        $html = $this->render($this->view(), ['theme' => 'light']);

        self::assertStringContainsString('data-mcas-light', $html);
        self::assertStringContainsString('data-mcas-form', $html, 'Same script hooks');
        self::assertStringNotContainsString('portlet', $html);
        self::assertStringNotContainsString('data-mcas-toggle', $html, 'No field chooser');
        [$bar, $more] = explode('data-mcas-more hidden', $html, 2);
        foreach (['ad', 'tur', 'donem', 'durum'] as $field) {
            self::assertStringContainsString('data-mcas-column="' . $field . '"', $bar, $field . ' is in the bar');
        }
        self::assertStringContainsString('data-mcas-column="tarih"', $more, 'The fifth field waits in the More filters panel');
        self::assertStringContainsString('data-mcas-more-toggle', $bar, 'The button that opens the panel is in the bar');
        self::assertMatchesRegularExpression('/More filters\s*<span class="badge[^"]*">1<\/span>/', $bar);
        self::assertStringContainsString('class="input-group-addon mas-range-label"', $more, 'A range is one box with its label inside');
        self::assertStringContainsString('data-mcas-date', $more, 'The dates are open to the page\'s date picker');
        self::assertSame(2, substr_count($more, 'form-control host-date"'), 'Both dates carry the host picker class');
        self::assertMatchesRegularExpression('/<span class="input-group-addon host-date-btn"/', $more, 'The calendar button is a direct child of .input-group');
        self::assertSame(1, substr_count($more, 'data-mcas-range-dash'), 'Only the dash is plain; the calendar addon keeps its own look');
        self::assertStringContainsString('data-mcas-more-close', $more, 'The panel has a Close button');
        self::assertStringNotContainsString('data-mcas-reset', $html, 'No Clear all without a search');
        self::assertStringNotContainsString('data-mcas-chips', $html, 'No chips without a search');
    }

    public function testAFieldCarryingAValueIsNeverBehindMoreFilters(): void
    {
        $html = $this->render($this->view(['s' => ['tarih' => ['from' => '01.09.2026']]]), ['theme' => 'light']);

        self::assertStringNotContainsString('data-mcas-more hidden', $html, 'A field with a value is in the bar, the panel is empty');
        self::assertStringContainsString('data-mcas-column="tarih"', $html);
        self::assertStringContainsString('data-mcas-reset', $html, 'Clear all while a search is in effect');
        self::assertStringContainsString('data-mcas-chip-clear="tarih"', $html, 'An applied filter is a removable chip');
        self::assertStringContainsString('01.09.2026 – …', $html, 'The chip states both ends of the range');
    }

    public function testTheLabelIsThePlaceholderAndStaysForScreenReaders(): void
    {
        $html = $this->render($this->view(), ['theme' => 'light']);

        self::assertStringContainsString('<label class="sr-only" for="mas-ad">Sınav</label>', $html);
        self::assertStringContainsString('placeholder="Sınav"', $html);
        self::assertStringContainsString('<option value="">Tür</option>', $html);
        self::assertStringContainsString('data-mcas-field="tur"', $html, 'Dependent list hook');
    }

    public function testFieldsRenderWithTheOpenSearchsThemeAndFallBackAfterItEnds(): void
    {
        $view = $this->view();
        $field = $view->field('ad');

        $this->runtime->start($view, ['theme' => 'light']);
        self::assertStringContainsString('sr-only', $this->runtime->field($field));
        $this->runtime->end($view);

        self::assertStringContainsString('page-header', $this->runtime->field($field), 'After the search ends, the configured theme');
    }

    public function testAnUnknownShortNameIsRejectedRatherThanQuietlyDefault(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->runtime->start($this->view(), ['theme' => 'darkk']);
    }
}
