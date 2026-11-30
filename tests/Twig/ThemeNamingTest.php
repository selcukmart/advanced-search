<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Twig;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Twig\SearchExtension;
use MartCode\AdvancedSearch\Twig\SearchRuntime;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * The bundle has to survive being dropped into an application that already has
 * its own stylesheet, its own scripts and its own element ids.
 *
 * Two namespaces do that, and this locks both:
 *   - CSS classes and element ids carry the configurable prefix, because they
 *     share a global namespace with the host.
 *   - Script hooks are fixed data-mcas-* attributes, because every query is
 *     scoped to a panel root and scoped attributes cannot collide.
 */
final class ThemeNamingTest extends TestCase
{
    private function render(string $prefix, array $query = []): string
    {
        $schema = (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create(
            'duplicates',
            new class implements SearchSchemaInterface {
                public function build(SearchSchemaBuilder $b): void
                {
                    $b->from('duplicate_match', 'm')
                        ->add('brans', TextType::class, ['column' => 'm.brans_id_low', 'label' => 'Branş'])
                        ->add('kurum', TextType::class, ['column' => 'm.kurum_id', 'label' => 'Kurum']);
                }
            }
        );

        $request = Request::create('/admin/duplicate-registration', 'GET', $query);
        $request->attributes->set('_route', 'duplicate_registration_listing');

        $view = (new ViewFactory(4, 'search_query', $prefix))
            ->create($schema, (new CriteriaFactory())->fromRequest($schema, $request), $request);

        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 2) . '/Resources/views', 'MartCodeAdvancedSearch');

        $twig = new Environment($files);
        $twig->addExtension(new SearchExtension());
        $runtime = new SearchRuntime($twig, SearchRuntime::DEFAULT_THEME, 4, []);
        $twig->addRuntimeLoader(new class ($runtime) implements RuntimeLoaderInterface {
            public function __construct(private readonly SearchRuntime $runtime)
            {
            }

            public function load(string $class): ?object
            {
                return $class === SearchRuntime::class ? $this->runtime : null;
            }
        });

        return $runtime->start($view) . $runtime->widget($view) . $runtime->end($view);
    }

    public function testPrefixReachesClassesAndIds(): void
    {
        $html = $this->render('yk');

        self::assertStringContainsString('class="col-sm-12"', $html);
        self::assertStringContainsString('yk-panel', $html);
        self::assertStringContainsString('id="yk-form"', $html);
        self::assertStringContainsString('id="yk-col-brans"', $html);
    }

    public function testChangingThePrefixLeavesNoTraceOfTheOldOne(): void
    {
        // The whole point: drop it into an application that already uses "mas"
        // for something else and nothing collides.
        self::assertStringNotContainsString('mas-', $this->render('yk'));
    }

    public function testScriptHooksAreFixedSoOneStaticFileServesAnyPrefix(): void
    {
        foreach (['mas', 'yk'] as $prefix) {
            $html = $this->render($prefix);

            self::assertStringContainsString('data-mcas-panel', $html);
            self::assertStringContainsString('data-mcas-prefix="' . $prefix . '"', $html);
            self::assertStringContainsString('data-mcas-scope="duplicate_registration_listing"', $html);
            self::assertStringContainsString('data-mcas-column="brans"', $html);
            self::assertStringContainsString('data-mcas-toggle="brans"', $html);
        }
    }

    public function testEveryFieldIsInTheDocumentSoOpeningOneCostsNoRoundTrip(): void
    {
        $html = $this->render('mas');

        // Both declared fields render, whether or not they start open.
        self::assertStringContainsString('data-mcas-column="brans"', $html);
        self::assertStringContainsString('data-mcas-column="kurum"', $html);
    }

    public function testAFieldCarryingAValueIsLockedOpen(): void
    {
        // An active filter the operator cannot see is the worst state this
        // screen can be in, so a stored preference must not close it.
        $html = $this->render('mas', ['s' => ['brans' => '368']]);

        self::assertStringContainsString('data-mcas-locked', $html);
        self::assertStringContainsString('disabled', $html);
    }

    public function testNoInlineStylesAnywhere(): void
    {
        // House rule, and a bundle that writes inline styles cannot be
        // restyled by the application that installs it.
        self::assertStringNotContainsString('style="', $this->render('mas'));
    }

    public function testTheProfilesSlotExistsAndIsEmpty(): void
    {
        // Saved searches and statistics profiles land here. The slot is in the
        // layout from the start so the title bar does not move when they come.
        $html = $this->render('mas');

        self::assertStringContainsString('portlet-title', $html);
        self::assertStringNotContainsString('search-links', $html);
    }
}
