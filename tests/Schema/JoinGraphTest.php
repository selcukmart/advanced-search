<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Schema;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Schema\Cardinality;
use MartCode\AdvancedSearch\Schema\JoinDefinition;
use MartCode\AdvancedSearch\Schema\JoinGraph;
use PHPUnit\Framework\TestCase;

/**
 * Join pruning is the reason this bundle exists, so the graph is tested on its
 * own before anything is built on top of it.
 */
final class JoinGraphTest extends TestCase
{
    private function graph(): JoinGraph
    {
        $graph = new JoinGraph();

        // kisi -> huviyet -> kume_iliskileri, the shape the first consuming
        // screen needs on both sides of a duplicate pair.
        $graph->add(new JoinDefinition('kisi', 'kisi', 'ki', 'ki.id = m.kisi_id_low', Cardinality::MANY_TO_ONE));
        $graph->add(new JoinDefinition('huviyet', 'huviyet', 'h', 'h.id = ki.huv_id', Cardinality::MANY_TO_ONE, 'kisi'));
        $graph->add(new JoinDefinition('kume', 'kume_iliskileri', 'ku', 'ku.kisi_id = ki.id', Cardinality::ONE_TO_MANY, 'kisi'));
        $graph->add(new JoinDefinition('sezon', 'sezon', 's', 's.id = m.season_id', Cardinality::MANY_TO_ONE));

        return $graph;
    }

    /** @return list<string> */
    private function names(array $joins): array
    {
        return array_map(static fn (JoinDefinition $j): string => $j->name, $joins);
    }

    public function testNothingRequestedMeansNothingJoined(): void
    {
        self::assertSame([], $this->graph()->resolve([]));
    }

    public function testOnlyTheRequestedBranchIsJoined(): void
    {
        // The whole point: asking for a season filter must not drag in kisi,
        // huviyet or kume.
        self::assertSame(['sezon'], $this->names($this->graph()->resolve(['sezon'])));
    }

    public function testDependenciesComeFirst(): void
    {
        self::assertSame(['kisi', 'huviyet'], $this->names($this->graph()->resolve(['huviyet'])));
    }

    public function testSharedDependencyIsJoinedOnce(): void
    {
        // Two fields both reaching through kisi. In the engine being replaced
        // each field repeated the join as a SQL string and a whitespace
        // difference produced a second join and a silent fan-out.
        $resolved = $this->names($this->graph()->resolve(['huviyet', 'kume']));

        self::assertSame(['kisi', 'huviyet', 'kume'], $resolved);
        self::assertSame(1, array_count_values($resolved)['kisi']);
    }

    public function testRequestOrderDoesNotBreakDependencyOrder(): void
    {
        $resolved = $this->names($this->graph()->resolve(['kume', 'huviyet', 'kisi']));

        self::assertSame('kisi', $resolved[0]);
        self::assertCount(3, $resolved);
    }

    public function testRepeatedRequestIsIdempotent(): void
    {
        self::assertSame(['kisi', 'huviyet'], $this->names($this->graph()->resolve(['huviyet', 'huviyet'])));
    }

    public function testDuplicateNameIsRejected(): void
    {
        $graph = $this->graph();

        $this->expectException(InvalidSchemaException::class);
        $graph->add(new JoinDefinition('kisi', 'kisi', 'x', 'x.id = 1', Cardinality::MANY_TO_ONE));
    }

    public function testMissingDependencyIsRejected(): void
    {
        $graph = new JoinGraph();
        $graph->add(new JoinDefinition('b', 'b', 'b', 'b.id = a.id', Cardinality::MANY_TO_ONE, 'a'));

        $this->expectException(InvalidSchemaException::class);
        $graph->validate();
    }

    public function testCycleIsReportedWithItsPath(): void
    {
        $graph = new JoinGraph();
        $graph->add(new JoinDefinition('a', 'a', 'a', '1=1', Cardinality::MANY_TO_ONE, 'b'));
        $graph->add(new JoinDefinition('b', 'b', 'b', '1=1', Cardinality::MANY_TO_ONE, 'a'));

        $this->expectException(InvalidSchemaException::class);
        $this->expectExceptionMessageMatches('/cycle/');
        $graph->validate();
    }

    public function testCardinalityTravelsWithTheJoin(): void
    {
        // The query layer protects aggregates using this, so it must survive
        // resolution rather than being recomputed.
        $kume = $this->graph()->resolve(['kume'])[1];

        self::assertTrue($kume->cardinality->fansOut());
    }
}
