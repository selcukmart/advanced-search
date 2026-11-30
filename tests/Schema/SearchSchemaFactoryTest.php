<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Schema;

use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Schema\Cardinality;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Schema\SearchSchemaFactory;
use MartCode\AdvancedSearch\Schema\SearchSchemaInterface;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;

final class SearchSchemaFactoryTest extends TestCase
{
    private function factory(): SearchSchemaFactory
    {
        return new SearchSchemaFactory(TypeRegistry::withDefaults());
    }

    public function testBuildsFromADeclarationObject(): void
    {
        $schema = $this->factory()->create('duplicates', new class implements SearchSchemaInterface {
            public function build(SearchSchemaBuilder $b): void
            {
                $b->from('duplicate_match', 'm')
                  ->join(table: 'kisi', alias: 'lo', on: 'lo.id = m.kisi_id_low', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_low')
                  ->add('brans', ChoiceType::class, [
                      'label' => 'Branş',
                      'column' => 'lo.brans_id',
                      'needsJoin' => 'kisi_low',
                      'choices' => [1 => 'Futbol'],
                  ]);
            }
        });

        self::assertSame('duplicates', $schema->id);
        self::assertSame('duplicate_match', $schema->table);
        self::assertSame('m', $schema->alias);
        self::assertSame('Branş', $schema->field('brans')->label());
        self::assertSame(['kisi_low'], $schema->field('brans')->needsJoin());
    }

    public function testBuildsFromAnArray(): void
    {
        // The array door exists for schemas whose fields are only known at
        // runtime, not as a migration path for the old declarations.
        $schema = $this->factory()->fromArray('dynamic', [
            'table' => 'user_meta',
            'alias' => 'um',
            'joins' => [
                ['table' => 'kisi', 'alias' => 'ki', 'on' => 'ki.id = um.kisi_id', 'cardinality' => Cardinality::MANY_TO_ONE],
            ],
            'fields' => [
                'value' => ['type' => TextType::class, 'options' => ['column' => 'um.value', 'needsJoin' => 'kisi']],
                'label' => ['type' => TextType::class, 'options' => ['column' => 'um.label']],
            ],
        ]);

        self::assertSame(['value', 'label'], array_keys($schema->fields()));
        self::assertTrue($schema->joins()->has('kisi'));
        self::assertSame(Predicate::CONTAINS, $schema->field('value')->predicate());
    }
}
