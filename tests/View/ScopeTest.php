<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\View;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The prefix is what makes the bundle droppable into an application that
 * already has its own stylesheet, its own scripts and its own element ids. The
 * scope is what keeps one operator's open-field choices on one screen.
 */
final class ScopeTest extends TestCase
{
    private function view(Request $request, string $prefix = 'mas'): \MartCode\AdvancedSearch\View\SearchView
    {
        $schema = (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create(
            'duplicates',
            new class implements SearchSchemaInterface {
                public function build(SearchSchemaBuilder $b): void
                {
                    $b->from('duplicate_match', 'm')
                        ->add('brans', TextType::class, ['column' => 'm.brans_id_low']);
                }
            }
        );

        return (new ViewFactory(4, 'search_query', $prefix))
            ->create($schema, (new CriteriaFactory())->fromRequest($schema, $request), $request);
    }

    public function testScopeIsTheRouteName(): void
    {
        // A screen is what the operator chooses their open fields for.
        $request = Request::create('/admin/duplicate-registration');
        $request->attributes->set('_route', 'duplicate_registration_listing');

        self::assertSame('duplicate_registration_listing', $this->view($request)->scope);
    }

    public function testTwoRoutesSharingOneSchemaDoNotShareTheirPreferences(): void
    {
        $a = Request::create('/a');
        $a->attributes->set('_route', 'screen_a');
        $b = Request::create('/b');
        $b->attributes->set('_route', 'screen_b');

        self::assertNotSame($this->view($a)->scope, $this->view($b)->scope);
    }

    public function testScopeFallsBackToTheSchemaOutsideRouting(): void
    {
        // Sub-requests, tests and console renders have no _route.
        self::assertSame('duplicates', $this->view(Request::create('/'))->scope);
    }

    public function testPrefixReachesTheView(): void
    {
        self::assertSame('yk', $this->view(Request::create('/'), 'yk')->prefix);
    }
}
