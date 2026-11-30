<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Schema;

use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Schema\Cardinality;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\NumberRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsException;

final class SearchSchemaBuilderTest extends TestCase
{
    private function builder(): SearchSchemaBuilder
    {
        return new SearchSchemaBuilder('test', TypeRegistry::withDefaults());
    }

    // ------------------------------------------------------------- loud failures

    public function testUnknownTypeThrows(): void
    {
        // The single most important assertion in this file. The replaced
        // engine accepted a type it had no implementation for and dropped the
        // field without a word; screens shipped for years missing filters
        // their own source declared.
        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessageMatches('/not registered/');

        $this->builder()->from('t')->add('x', 'App\\Nope', ['column' => 't.x']);
    }

    public function testUnknownOptionThrows(): void
    {
        $this->expectException(OptionsException::class);

        $this->builder()->from('t')->add('x', TextType::class, ['column' => 't.x', 'colunm' => 'typo']);
    }

    public function testMissingRequiredOptionThrows(): void
    {
        $this->expectException(OptionsException::class);

        $this->builder()->from('t')->add('x', TextType::class, []);
    }

    public function testChoiceTypeRequiresChoices(): void
    {
        $this->expectException(OptionsException::class);

        $this->builder()->from('t')->add('x', ChoiceType::class, ['column' => 't.x']);
    }

    public function testDuplicateFieldThrows(): void
    {
        $b = $this->builder()->from('t')->add('x', TextType::class, ['column' => 't.x']);

        $this->expectException(InvalidSchemaException::class);
        $b->add('x', TextType::class, ['column' => 't.y']);
    }

    public function testFieldNeedingAnUndeclaredJoinThrows(): void
    {
        $b = $this->builder()
            ->from('t')
            ->add('x', TextType::class, ['column' => 'h.ad', 'needsJoin' => 'huviyet']);

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessageMatches('/never declares/');
        $b->build();
    }

    public function testBuildWithoutBaseTableThrows(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->builder()->build();
    }

    public function testBindQueryParamBeforeAnyFieldThrows(): void
    {
        $this->expectException(InvalidSchemaException::class);
        $this->builder()->from('t')->bindQueryParam('durum');
    }

    // ------------------------------------------------------------- defaults

    public function testPredicateFallsBackToTheType(): void
    {
        $schema = $this->builder()
            ->from('t')
            ->add('name', TextType::class, ['column' => 't.name'])
            ->add('status', ChoiceType::class, ['column' => 't.status', 'choices' => []])
            ->add('created', DateRangeType::class, ['column' => 't.created'])
            ->add('amount', NumberRangeType::class, ['column' => 't.amount'])
            ->build();

        self::assertSame(Predicate::CONTAINS, $schema->field('name')->predicate());
        self::assertSame(Predicate::EQUALS, $schema->field('status')->predicate());
        self::assertSame(Predicate::BETWEEN, $schema->field('created')->predicate());
        self::assertSame(Predicate::BETWEEN, $schema->field('amount')->predicate());
    }

    public function testSortCategoryComesFromTheType(): void
    {
        $schema = $this->builder()
            ->from('t')
            ->add('name', TextType::class, ['column' => 't.name'])
            ->add('created', DateRangeType::class, ['column' => 't.created'])
            ->build();

        // Feeds sorting.default_direction: text ascending, dates descending.
        self::assertSame('text', $schema->field('name')->sortCategory());
        self::assertSame('date', $schema->field('created')->sortCategory());
    }

    public function testLabelFallsBackToTheFieldName(): void
    {
        $schema = $this->builder()->from('t')->add('name', TextType::class, ['column' => 't.name'])->build();

        self::assertSame('name', $schema->field('name')->label());
    }

    public function testNeedsJoinAcceptsAStringOrAList(): void
    {
        $schema = $this->builder()
            ->from('m')
            ->join(table: 'kisi', alias: 'ki', on: 'ki.id = m.kisi_id', cardinality: Cardinality::MANY_TO_ONE)
            ->join(table: 'huviyet', alias: 'h', on: 'h.id = ki.huv_id', cardinality: Cardinality::MANY_TO_ONE, dependsOn: 'kisi')
            ->add('one', TextType::class, ['column' => 'h.ad', 'needsJoin' => 'huviyet'])
            ->add('many', TextType::class, ['column' => 'h.soyad', 'needsJoin' => ['kisi', 'huviyet']])
            ->build();

        self::assertSame(['huviyet'], $schema->field('one')->needsJoin());
        self::assertSame(['kisi', 'huviyet'], $schema->field('many')->needsJoin());
    }

    // ------------------------------------------------------------- built schema

    public function testJoinNameDefaultsToTheTableButCanDiffer(): void
    {
        // Two joins onto the same table, one per side of a pair. They must be
        // separately nameable or the second silently replaces the first.
        $schema = $this->builder()
            ->from('duplicate_match', 'm')
            ->join(table: 'kisi', alias: 'lo', on: 'lo.id = m.kisi_id_low', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_low')
            ->join(table: 'kisi', alias: 'hi', on: 'hi.id = m.kisi_id_high', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_high')
            ->build();

        self::assertTrue($schema->joins()->has('kisi_low'));
        self::assertTrue($schema->joins()->has('kisi_high'));
        self::assertSame('kisi', $schema->joins()->get('kisi_high')->table);
    }

    public function testQueryParamsAreOnlyTheDeclaredOnes(): void
    {
        $schema = $this->builder()
            ->from('t')
            ->add('status', ChoiceType::class, ['column' => 't.status', 'choices' => []])
            ->bindQueryParam('durum')
            ->add('name', TextType::class, ['column' => 't.name'])
            ->build();

        self::assertSame(['durum'], array_keys($schema->queryParamFields()));
        self::assertSame('status', $schema->queryParamFields()['durum']->name);
    }

    public function testGroupableAndOrderableAreOptIn(): void
    {
        $schema = $this->builder()
            ->from('t')
            ->add('a', TextType::class, ['column' => 't.a', 'orderable' => true])
            ->add('b', ChoiceType::class, ['column' => 't.b', 'choices' => [], 'groupable' => true, 'groupLabel' => 'Duruma göre'])
            ->add('c', TextType::class, ['column' => 't.c'])
            ->build();

        self::assertSame(['a'], array_keys($schema->orderableFields()));
        self::assertSame(['b'], array_keys($schema->groupableFields()));
        self::assertSame('Duruma göre', $schema->field('b')->groupLabel());
    }

    public function testDontUseInSqlMarksAFieldUnfilterable(): void
    {
        $schema = $this->builder()
            ->from('t')
            ->add('computed', TextType::class, ['column' => 't.x', 'dont_use_in_sql' => true])
            ->build();

        self::assertFalse($schema->field('computed')->isFilterable());
    }

    public function testExtraCarriesFieldDataForCustomPredicates(): void
    {
        // A pair table's filter spans two columns; the predicate has to learn
        // that from somewhere, and a service per field is not somewhere.
        $schema = $this->builder()
            ->from('duplicate_match', 'm')
            ->add('brans', TextType::class, [
                'column' => 'm.brans_id_low',
                'custom_predicate' => 'app.search.either_side',
                'extra' => ['columns' => ['m.brans_id_low', 'm.brans_id_high']],
            ])
            ->build();

        self::assertSame(
            ['m.brans_id_low', 'm.brans_id_high'],
            $schema->field('brans')->option('extra')['columns']
        );
    }

    public function testUnknownFieldLookupThrows(): void
    {
        $schema = $this->builder()->from('t')->add('a', TextType::class, ['column' => 't.a'])->build();

        $this->expectException(InvalidSchemaException::class);
        $schema->field('nope');
    }
}
