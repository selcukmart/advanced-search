<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\View;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use MartCode\AdvancedSearch\View\SearchView;
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ViewFactoryTest extends TestCase
{
    private function schema(): SearchSchema
    {
        return (new SearchSchemaBuilder('s', TypeRegistry::withDefaults()))
            ->from('t')
            ->add('ad', TextType::class, ['column' => 't.ad', 'label' => 'Ad', 'orderable' => true])
            ->add('soyad', TextType::class, ['column' => 't.soyad'])
            ->add('durum', ChoiceType::class, ['column' => 't.durum', 'choices' => [0 => 'Hayır', 1 => 'Evet']])
            ->add('tespit', DateRangeType::class, ['column' => 't.tespit', 'orderable' => true])
            ->add('gizli', TextType::class, ['column' => 't.gizli'])
            ->add('her_zaman', TextType::class, ['column' => 't.hz', 'always_visible' => true])
            ->build();
    }

    private function view(array $query, int $initiallyVisible = 2): SearchView
    {
        $schema = $this->schema();
        $request = Request::create('/admin/x', 'GET', $query);
        $criteria = (new CriteriaFactory())->fromRequest($schema, $request);

        return (new ViewFactory($initiallyVisible))->create($schema, $criteria, $request);
    }

    // ------------------------------------------------------------ visibility

    public function testFirstFieldsAreOpenTheRestAreFolded(): void
    {
        $view = $this->view([]);

        self::assertSame(['ad', 'soyad', 'her_zaman'], array_map(
            static fn ($f): string => $f->name,
            $view->visibleFields()
        ));
    }

    public function testASearchedFieldOpensItselfEvenIfFolded(): void
    {
        // Otherwise the operator cannot see - let alone correct - the filter
        // that is shaping the results in front of them.
        $view = $this->view(['s' => ['gizli' => 'x']]);

        self::assertTrue($view->field('gizli')->visible);
    }

    public function testARejectedFieldAlsoOpens(): void
    {
        $view = $this->view(['s' => ['tespit' => ['from' => 'dün', 'to' => '']]]);

        self::assertTrue($view->field('tespit')->visible);
        self::assertNotNull($view->field('tespit')->rejected);
        self::assertTrue($view->hasRejections());
    }

    public function testAlwaysVisibleIgnoresThePosition(): void
    {
        self::assertTrue($this->view([])->field('her_zaman')->visible);
    }

    // ------------------------------------------------------------- stickiness

    public function testBoxesKeepWhatWasSearchedFor(): void
    {
        self::assertSame('ahmet', $this->view(['s' => ['ad' => 'ahmet']])->field('ad')->value);
    }

    public function testChoiceRemembersItsSelection(): void
    {
        // Including "0", which a truthiness check would lose.
        $field = $this->view(['s' => ['durum' => '0']])->field('durum');

        self::assertTrue($field->isSelected(0));
        self::assertFalse($field->isSelected(1));
    }

    public function testDateComesBackInTheFormatItsFieldParses(): void
    {
        // Not in whatever the column stores: the form has to be able to read
        // its own output back.
        $field = $this->view(['s' => ['tespit' => ['from' => '01.03.2026', 'to' => '31.03.2026']]])->field('tespit');

        self::assertSame('01.03.2026', $field->fromValue());
        self::assertSame('31.03.2026', $field->toValue());
    }

    public function testInputNamesFollowTheProtocol(): void
    {
        $field = $this->view([])->field('tespit');

        self::assertSame('s[tespit]', $field->inputName);
        self::assertSame('s[tespit][from]', $field->fromName());
        self::assertSame('s[tespit][to]', $field->toName());
    }

    // ------------------------------------------------------------- sorting

    public function testSortLinkCarriesTheRestOfTheQueryString(): void
    {
        // Without this, clicking a column header drops the search that was
        // just run - including a saved-search token.
        $url = $this->view(['search_query' => 'abc123', 'tip' => '1'])->field('ad')->sortUrl;

        self::assertStringContainsString('search_query=abc123', $url);
        self::assertStringContainsString('tip=1', $url);
        self::assertStringContainsString('sort=ad', $url);
    }

    public function testFirstClickDirectionFollowsTheFieldType(): void
    {
        // Text forwards, dates backwards. A blanket asc opens every date
        // column at its oldest row.
        self::assertStringContainsString('dir=asc', $this->view([])->field('ad')->sortUrl);
        self::assertStringContainsString('dir=desc', $this->view([])->field('tespit')->sortUrl);
    }

    public function testClickingTheSortedColumnFlipsIt(): void
    {
        $view = $this->view(['sort' => 'ad', 'dir' => 'asc']);

        self::assertTrue($view->field('ad')->sorted);
        self::assertStringContainsString('dir=desc', $view->field('ad')->sortUrl);
    }

    public function testNonOrderableFieldHasNoSortLink(): void
    {
        self::assertNull($this->view([])->field('soyad')->sortUrl);
    }

    // ------------------------------------------------------------ panel

    public function testPanelOpensWhenASearchIsInEffect(): void
    {
        // Collapsed filters over filtered results is a confusing place to land.
        self::assertFalse($this->view([])->active);
        self::assertTrue($this->view(['s' => ['ad' => 'x']])->active);
    }

    public function testPageContextIsCarriedThroughThePost(): void
    {
        // ?tip=1 identifies the screen; losing it on submit lands the operator
        // somewhere else entirely.
        $view = $this->view(['tip' => '1', 'sort' => 'ad', 'search_query' => 'abc']);

        self::assertSame(['tip' => '1'], $view->hidden);
    }
}
