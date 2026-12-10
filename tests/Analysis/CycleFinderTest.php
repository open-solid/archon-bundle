<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Analysis;

use OpenSolid\ArchonBundle\Analysis\CycleFinder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CycleFinderTest extends TestCase
{
    /**
     * @param array<string, list<string>> $edges
     * @param list<list<string>>          $expected
     */
    #[DataProvider('provideGraphs')]
    public function testFind(array $edges, array $expected): void
    {
        $graph = [];
        foreach ($edges as $node => $targets) {
            $graph[$node] = array_fill_keys($targets, true);
        }

        self::assertSame($expected, (new CycleFinder())->find($graph));
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, list<list<string>>}>
     */
    public static function provideGraphs(): iterable
    {
        yield 'empty graph' => [[], []];
        yield 'no cycle' => [['A' => ['B', 'C'], 'B' => ['C']], []];
        yield 'two nodes' => [['B' => ['A'], 'A' => ['B']], [['A', 'B', 'A']]];
        yield 'three nodes' => [['C' => ['A'], 'A' => ['B'], 'B' => ['C']], [['A', 'B', 'C', 'A']]];
        yield 'two cycles' => [['A' => ['B'], 'B' => ['A'], 'C' => ['D'], 'D' => ['C']], [['A', 'B', 'A'], ['C', 'D', 'C']]];
        yield 'cycle behind an entry node' => [['X' => ['A'], 'A' => ['B'], 'B' => ['A']], [['A', 'B', 'A']]];
        yield 'two cycles through one node' => [['A' => ['B', 'C'], 'B' => ['A'], 'C' => ['A']], [['A', 'B', 'A'], ['A', 'C', 'A']]];
        yield 'node with a link to itself' => [['A' => ['A']], [['A', 'A']]];
    }

    public function testLongChainDoesNotExceedTheCallStack(): void
    {
        $graph = [];
        for ($i = 0; $i < 50_000; ++$i) {
            $graph['N'.$i] = ['N'.($i + 1) => true];
        }

        self::assertSame([], (new CycleFinder())->find($graph));

        $graph['N50000'] = ['N49998' => true];

        self::assertSame([['N49998', 'N49999', 'N50000', 'N49998']], (new CycleFinder())->find($graph));
    }
}
