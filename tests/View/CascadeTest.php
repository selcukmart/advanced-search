<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\View;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\{SearchSchemaBuilder, SearchSchemaFactory, SearchSchemaInterface};
use MartCode\AdvancedSearch\Type\{ChoiceType, TypeRegistry};
use MartCode\AdvancedSearch\View\ViewFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Narrowing the parent list narrows its child, and it happens in the browser.
 *
 * A round trip per selection needs an endpoint, and an endpoint that lists
 * rows needs its own authorisation story - which is a second place to get
 * wrong what the server already decided this operator may see. Declaring each
 * option's parent needs neither.
 */
final class CascadeTest extends TestCase
{
    private function field(string $name, array $over = []): \MartCode\AdvancedSearch\View\SearchFieldView
    {
        $schema = (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create(
            'duplicates',
            new class ($over) implements SearchSchemaInterface {
                public function __construct(private readonly array $over)
                {
                }

                public function build(SearchSchemaBuilder $b): void
                {
                    $b->from('duplicate_match', 'm')
                        ->add('kurum', ChoiceType::class, ['column' => 'm.kurum_id', 'choices' => [9 => 'Merkez']])
                        ->add('sube', ChoiceType::class, array_merge([
                            'column' => 'm.sube_id',
                            'choices' => [10 => 'Eryaman', 19 => 'Çayyolu'],
                            'depends_on' => 'kurum',
                        ], $this->over));
                }
            }
        );

        $request = Request::create('/');
        $view = (new ViewFactory())->create($schema, (new CriteriaFactory())->fromRequest($schema, $request), $request);

        return $view->field($name);
    }

    public function testOneDependencyIsNormalisedToTheGeneralShape(): void
    {
        // A schema with a single parent writes the short form; the view hands
        // the theme the same shape either way, so a theme never has to ask
        // which it got.
        $field = $this->field('sube', ['choice_parents' => [10 => 9, 19 => 9]]);

        self::assertSame([10 => ['kurum' => 9], 19 => ['kurum' => 9]], $field->choiceParents);
        self::assertSame(['kurum'], $field->dependsOn);
    }

    public function testSeveralDependenciesArriveAsDeclared(): void
    {
        /*
         * The case that forced this: a group belongs to a branch AND to a
         * season, and narrowing by only one of them still leaves the operator
         * scrolling past two thousand entries.
         */
        $field = $this->field('sube', [
            'depends_on' => ['kurum', 'sezon'],
            'choice_parents' => [10 => ['kurum' => 9, 'sezon' => 13]],
        ]);

        self::assertSame(['kurum', 'sezon'], $field->dependsOn);
        self::assertSame([10 => ['kurum' => 9, 'sezon' => 13]], $field->choiceParents);
    }

    public function testParentsMayArriveAsACallableLikeChoicesDo(): void
    {
        // Resolved in the factory, so a theme never has to know that either
        // of them can be a closure.
        $field = $this->field('sube', ['choice_parents' => static fn (): array => [10 => 9]]);

        self::assertSame([10 => ['kurum' => 9]], $field->choiceParents);
    }

    public function testAFlatListDeclaresNothingAndKeepsWorking(): void
    {
        self::assertSame([], $this->field('sube')->choiceParents);
    }

    public function testTheDependencyIsAlwaysAListEvenWhenOneWasDeclared(): void
    {
        self::assertSame(['kurum'], $this->field('sube')->dependsOn);
    }

    public function testAFieldThatDependsOnNothingSaysSo(): void
    {
        self::assertSame([], $this->field('kurum')->dependsOn);
    }
}
