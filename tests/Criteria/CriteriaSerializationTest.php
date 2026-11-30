<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Criteria;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\NumberRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * What a saved search persists is the question, never the generated SQL.
 * The old search_links table stored four session buckets and raw SQL
 * fragments, which made a saved search unreadable and unmovable.
 */
final class CriteriaSerializationTest extends TestCase
{
    private CriteriaFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new CriteriaFactory();
    }

    private function schema(): SearchSchema
    {
        return (new SearchSchemaBuilder('s', TypeRegistry::withDefaults()))
            ->from('t')
            ->add('ad', TextType::class, ['column' => 't.ad', 'orderable' => true])
            ->add('brans', ChoiceType::class, ['column' => 't.brans', 'choices' => [], 'multiple' => true, 'groupable' => true])
            ->add('tespit', DateRangeType::class, ['column' => 't.tespit'])
            ->add('tutar', NumberRangeType::class, ['column' => 't.tutar', 'scale' => 2])
            ->build();
    }

    private function roundTrip(array $query): array
    {
        $schema = $this->schema();
        $original = $this->factory->fromRequest($schema, Request::create('/', 'GET', $query));

        $json = json_encode($this->factory->toArray($original), JSON_THROW_ON_ERROR);
        $restored = $this->factory->fromArray($schema, json_decode($json, true, 512, JSON_THROW_ON_ERROR));

        return [$original, $restored, $json];
    }

    public function testScalarAndListSurviveTheRoundTrip(): void
    {
        [$original, $restored] = $this->roundTrip(['s' => ['ad' => 'ahmet', 'brans' => ['4', '5']]]);

        self::assertSame($original->filter('ad')->value, $restored->filter('ad')->value);
        self::assertSame($original->filter('brans')->list(), $restored->filter('brans')->list());
        self::assertSame(Predicate::IN, $restored->filter('brans')->predicate);
    }

    public function testDateRangeSurvivesToTheSecond(): void
    {
        // Including the 23:59:59 upper bound: losing it silently drops the
        // last day of every saved range.
        [$original, $restored] = $this->roundTrip(['s' => ['tespit' => ['from' => '01.03.2026', 'to' => '31.03.2026']]]);

        self::assertEquals($original->filter('tespit')->range()->from, $restored->filter('tespit')->range()->from);
        self::assertSame(
            $original->filter('tespit')->range()->to->format('Y-m-d H:i:s'),
            $restored->filter('tespit')->range()->to->format('Y-m-d H:i:s')
        );
    }

    public function testNumberRangeSurvivesItsScale(): void
    {
        [$original, $restored] = $this->roundTrip(['s' => ['tutar' => ['from' => '1.250,50', 'to' => '']]]);

        self::assertSame($original->filter('tutar')->range()->from, $restored->filter('tutar')->range()->from);
    }

    public function testSortingAndGroupingSurvive(): void
    {
        [$original, $restored] = $this->roundTrip(['sort' => 'ad', 'dir' => 'desc', 'g' => ['brans']]);

        self::assertSame($original->sorting->field, $restored->sorting->field);
        self::assertSame('desc', $restored->sorting->direction);
        self::assertSame(['brans'], $restored->grouping->fields);
    }

    public function testStoredDocumentIsReadable(): void
    {
        // A stored search should be reviewable by a human, which is the point
        // of storing criteria rather than SQL.
        [, , $json] = $this->roundTrip(['s' => ['ad' => 'ahmet']]);

        self::assertStringContainsString('"field":"ad"', $json);
        self::assertStringContainsString('"predicate":"contains"', $json);
        self::assertStringContainsString('"value":"ahmet"', $json);
        self::assertStringNotContainsString('SELECT', $json);
        self::assertStringNotContainsString('LIKE', $json);
    }

    public function testFieldRemovedFromTheSchemaIsDroppedNotFatal(): void
    {
        // Schemas change between saving and loading. Losing the filter is
        // right; failing the page is not.
        $stored = ['filters' => [['field' => 'kaldirildi', 'predicate' => 'eq', 'value' => 'x']]];

        self::assertTrue($this->factory->fromArray($this->schema(), $stored)->isEmpty());
    }

    public function testUnknownPredicateIsDropped(): void
    {
        $stored = ['filters' => [['field' => 'ad', 'predicate' => 'regex', 'value' => 'x']]];

        self::assertTrue($this->factory->fromArray($this->schema(), $stored)->isEmpty());
    }

    public function testEmptyCriteriaSerializeToAnEmptyFilterList(): void
    {
        $data = $this->factory->toArray($this->factory->fromArray($this->schema(), []));

        self::assertSame(['filters' => []], $data);
    }
}
