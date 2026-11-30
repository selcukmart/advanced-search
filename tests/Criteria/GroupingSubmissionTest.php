<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Criteria;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The panel submits by POST, so everything the operator ticked has to survive
 * the submission - including the statistics boxes.
 */
final class GroupingSubmissionTest extends TestCase
{
    private function schema(): \MartCode\AdvancedSearch\Schema\SearchSchema
    {
        return (new SearchSchemaFactory(TypeRegistry::withDefaults()))->create(
            'duplicates',
            new class implements SearchSchemaInterface {
                public function build(SearchSchemaBuilder $b): void
                {
                    $b->from('duplicate_match', 'm')
                        ->add('kural', ChoiceType::class, ['column' => 'm.rule', 'choices' => [], 'groupable' => true])
                        ->add('ad', TextType::class, ['column' => 'm.ad']);
                }
            }
        );
    }

    public function testGroupingSurvivesAPostSubmission(): void
    {
        // Reading it from the query string only was a real defect: every box
        // the operator ticked vanished on the way in, and the screen came back
        // filtered with no tallies and no explanation.
        $request = Request::create('/', 'POST', ['s' => ['ad' => 'x'], 'g' => ['kural']]);

        self::assertSame(['kural'], (new CriteriaFactory())->fromRequest($this->schema(), $request)->grouping->fields);
    }

    public function testGroupingStillArrivesFromALink(): void
    {
        // A saved statistics profile is a link, not a form submission.
        $request = Request::create('/?g[]=kural', 'GET');

        self::assertSame(['kural'], (new CriteriaFactory())->fromRequest($this->schema(), $request)->grouping->fields);
    }

    public function testAFieldTheSchemaDoesNotDeclareGroupableIsDropped(): void
    {
        $request = Request::create('/', 'POST', ['g' => ['ad']]);

        self::assertSame([], (new CriteriaFactory())->fromRequest($this->schema(), $request)->grouping->fields);
    }
}
