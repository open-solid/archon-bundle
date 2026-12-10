<?php

declare(strict_types=1);

/*
 * This file is part of OpenSolid package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenSolid\ArchonBundle\Analysis;

/**
 * Finds the cycles in a directed graph.
 */
final class CycleFinder
{
    /**
     * @param array<string, array<string, true>> $graph node => the nodes that it points to
     *
     * @return list<list<string>> each cycle has its first node again at the end
     */
    public function find(array $graph): array
    {
        $cycles = [];
        $done = [];

        foreach (array_keys($graph) as $node) {
            $this->visit((string) $node, [], $graph, $done, $cycles);
        }

        return array_values($cycles);
    }

    /**
     * @param list<string>                       $path   the nodes from the start node to the current node
     * @param array<string, array<string, true>> $graph
     * @param array<string, true>                $done   the nodes that need no more visits
     * @param array<string, list<string>>        $cycles
     */
    private function visit(string $node, array $path, array $graph, array &$done, array &$cycles): void
    {
        $start = array_search($node, $path, true);

        if (false !== $start) {
            $cycle = [$node, ...\array_slice($path, $start + 1)];

            // Start each cycle at its first node in alphabetical order, to report it one time only.
            $first = 0;
            foreach ($cycle as $i => $name) {
                if ($name < $cycle[$first]) {
                    $first = $i;
                }
            }
            $cycle = [...\array_slice($cycle, $first), ...\array_slice($cycle, 0, $first)];
            $cycles[implode(' -> ', $cycle)] = [...$cycle, $cycle[0]];

            return;
        }

        if (isset($done[$node])) {
            return;
        }

        $path[] = $node;
        foreach (array_keys($graph[$node] ?? []) as $next) {
            $this->visit((string) $next, $path, $graph, $done, $cycles);
        }
        $done[$node] = true;
    }
}
