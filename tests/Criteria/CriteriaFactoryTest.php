<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Criteria;

use MartCode\AdvancedSearch\Criteria\CriteriaFactory;
use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Criteria\RangeValue;
use MartCode\AdvancedSearch\Criteria\Sorting;
use MartCode\AdvancedSearch\Schema\Cardinality;
use MartCode\AdvancedSearch\Schema\SearchSchema;
use MartCode\AdvancedSearch\Schema\SearchSchemaBuilder;
use MartCode\AdvancedSearch\Type\ChoiceType;
use MartCode\AdvancedSearch\Type\DateRangeType;
use MartCode\AdvancedSearch\Type\NumberRangeType;
use MartCode\AdvancedSearch\Type\TextType;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CriteriaFactoryTest extends TestCase
{
    private CriteriaFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new CriteriaFactory();
    }

    private function schema(): SearchSchema
    {
        return (new SearchSchemaBuilder('duplicates', TypeRegistry::withDefaults()))
            ->from('duplicate_match', 'm')
            ->join(table: 'kisi', alias: 'lo', on: 'lo.id = m.kisi_id_low', cardinality: Cardinality::MANY_TO_ONE, name: 'kisi_low')
            ->join(table: 'huviyet', alias: 'h', on: 'h.id = lo.huv_id', cardinality: Cardinality::MANY_TO_ONE, dependsOn: 'kisi_low', name: 'huviyet_low')

            ->add('ad', TextType::class, ['column' => 'h.ad', 'needsJoin' => 'huviyet_low', 'orderable' => true])
            ->add('aktif', ChoiceType::class, ['column' => 'm.status', 'choices' => [0 => 'Hayır', 1 => 'Evet']])
            ->bindQueryParam('durum')
            ->add('brans', ChoiceType::class, ['column' => 'lo.brans_id', 'needsJoin' => 'kisi_low', 'choices' => [], 'multiple' => true, 'groupable' => true])
            ->add('tespit', DateRangeType::class, ['column' => 'm.detected_at', 'orderable' => true])
            ->add('tutar', NumberRangeType::class, ['column' => 'm.amount', 'scale' => 2])
            ->add('hesaplanan', TextType::class, ['column' => 'm.computed', 'dont_use_in_sql' => true])
            ->build();
    }

    private function get(array $query): \MartCode\AdvancedSearch\Criteria\Criteria
    {
        return $this->factory->fromRequest($this->schema(), Request::create('/', 'GET', $query));
    }

    // ------------------------------------------------- three-valued logic

    public function testBlankMeansNoFilter(): void
    {
        self::assertTrue($this->get(['s' => ['ad' => '', 'aktif' => '']])->isEmpty());
    }

    public function testWhitespaceOnlyIsAlsoBlank(): void
    {
        self::assertFalse($this->get(['s' => ['ad' => '   ']])->has('ad'));
    }

    public function testZeroIsAValueNotAnAbsence(): void
    {
        // "Durum: Hayır" is a real question. A truthiness check drops it, and
        // the filter silently stops working for exactly one of its options.
        $criteria = $this->get(['s' => ['aktif' => '0']]);

        self::assertTrue($criteria->has('aktif'));
        self::assertSame('0', $criteria->filter('aktif')->value);
    }

    public function testValuesAreTrimmed(): void
    {
        self::assertSame('ahmet', $this->get(['s' => ['ad' => '  ahmet  ']])->filter('ad')->value);
    }

    // --------------------------------------------------------- ignored input

    public function testUnknownFieldIsIgnored(): void
    {
        // A stale bookmark or a hand-edited URL must not take the page down.
        self::assertTrue($this->get(['s' => ['nope' => 'x']])->isEmpty());
    }

    public function testUndeclaredQueryKeyIsIgnored(): void
    {
        // Only bindQueryParam opens a plain key. The old engine translated a
        // `__` in ANY get key into a `.` and fed it to the WHERE clause.
        self::assertTrue($this->get(['m__status' => '1', 'brans_id' => '4'])->isEmpty());
    }

    public function testDeclaredQueryParamIsADeepLink(): void
    {
        $criteria = $this->get(['durum' => '1']);

        self::assertTrue($criteria->has('aktif'));
        self::assertSame('1', $criteria->filter('aktif')->value);
    }

    public function testSubmittedFieldWinsOverTheDeepLink(): void
    {
        self::assertSame('0', $this->get(['durum' => '1', 's' => ['aktif' => '0']])->filter('aktif')->value);
    }

    public function testDontUseInSqlFieldNeverBecomesAFilter(): void
    {
        self::assertFalse($this->get(['s' => ['hesaplanan' => 'x']])->has('hesaplanan'));
    }

    // ----------------------------------------------------- predicate choice

    public function testMultipleChoiceBecomesIn(): void
    {
        // Left as equality this compares a column to a list and fails at the
        // database, far from the declaration that caused it.
        $filter = $this->get(['s' => ['brans' => ['4', '5']]])->filter('brans');

        self::assertSame(Predicate::IN, $filter->predicate);
        self::assertSame(['4', '5'], $filter->list());
    }

    public function testEmptyEntriesInAMultiSelectAreDropped(): void
    {
        // Browsers submit an empty option alongside real ones.
        self::assertSame(['4'], $this->get(['s' => ['brans' => ['', '4']]])->filter('brans')->list());
    }

    public function testTextDefaultsToContains(): void
    {
        self::assertSame(Predicate::CONTAINS, $this->get(['s' => ['ad' => 'x']])->filter('ad')->predicate);
    }

    // ----------------------------------------------------------- ranges

    public function testDateRangeParsesBothBounds(): void
    {
        $range = $this->get(['s' => ['tespit' => ['from' => '01.03.2026', 'to' => '31.03.2026']]])
            ->filter('tespit')->range();

        self::assertSame('2026-03-01 00:00:00', $range->from->format('Y-m-d H:i:s'));
        // The upper bound names a day and must cover it, or the last record
        // of the month goes missing.
        self::assertSame('2026-03-31 23:59:59', $range->to->format('Y-m-d H:i:s'));
    }

    public function testOpenEndedRangeIsALegitimateSearch(): void
    {
        $range = $this->get(['s' => ['tespit' => ['from' => '01.03.2026', 'to' => '']]])->filter('tespit')->range();

        self::assertTrue($range->isOpenEnded());
        self::assertNull($range->to);
    }

    public function testReversedBoundsAreSwappedNotRejected(): void
    {
        $range = $this->get(['s' => ['tutar' => ['from' => '500', 'to' => '100']]])->filter('tutar')->range();

        self::assertSame(100.0, $range->from);
        self::assertSame(500.0, $range->to);
    }

    public function testTurkishNumberFormatIsUnderstood(): void
    {
        $range = $this->get(['s' => ['tutar' => ['from' => '1.250,50', 'to' => '']]])->filter('tutar')->range();

        self::assertSame(1250.5, $range->from);
    }

    public function testUnparseableInputIsRecordedNotSwallowed(): void
    {
        // Ignoring it silently leaves the operator looking at unfiltered
        // results wondering why - the same class of failure as a field that
        // never renders.
        $criteria = $this->get(['s' => ['tespit' => ['from' => 'dün', 'to' => '']]]);

        self::assertFalse($criteria->has('tespit'));
        self::assertArrayHasKey('tespit', $criteria->rejected());
    }

    // --------------------------------------------------------- sorting, grouping

    public function testSortMustBeDeclaredOrderable(): void
    {
        self::assertNull($this->get(['sort' => 'aktif', 'dir' => 'asc'])->sorting);
    }

    public function testFirstClickDirectionComesFromTheFieldType(): void
    {
        // Text forwards, dates backwards. The old engine used asc everywhere,
        // so every date column opened at its oldest row.
        self::assertSame(Sorting::ASC, $this->get(['sort' => 'ad'])->sorting->direction);
        self::assertSame(Sorting::DESC, $this->get(['sort' => 'tespit'])->sorting->direction);
    }

    public function testExplicitDirectionWins(): void
    {
        self::assertSame(Sorting::ASC, $this->get(['sort' => 'tespit', 'dir' => 'asc'])->sorting->direction);
    }

    public function testGroupMustBeDeclaredGroupable(): void
    {
        self::assertSame(['brans'], $this->get(['g' => ['brans', 'ad']])->grouping->fields);
    }

    // --------------------------------------------------------- pruning input

    public function testTouchedFieldsCoverAllThreeAxes(): void
    {
        $criteria = $this->get([
            's' => ['ad' => 'ahmet'],
            'sort' => 'tespit',
            'g' => ['brans'],
        ]);

        self::assertSame(['ad', 'tespit', 'brans'], $criteria->touchedFields());
    }

    public function testUntouchedFieldsContributeNothing(): void
    {
        // This is what join pruning reads. A screen with sixty filters and one
        // submitted value must reach for one field.
        self::assertSame(['ad'], $this->get(['s' => ['ad' => 'ahmet']])->touchedFields());
    }

    public function testPostIsReadFromTheBody(): void
    {
        $criteria = $this->factory->fromRequest(
            $this->schema(),
            Request::create('/', 'POST', ['s' => ['ad' => 'ahmet']])
        );

        self::assertSame('ahmet', $criteria->filter('ad')->value);
    }
}
