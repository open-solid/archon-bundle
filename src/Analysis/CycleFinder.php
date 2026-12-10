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
     * The search has no recursion, thus a long chain of nodes cannot
     * exceed the call stack. It visits each node and each edge one time.
     *
     * @param array<string, array<string, true>> $graph node => the nodes that it points to
     *
     * @return list<list<string>> each cycle has its first node again at the end
     */
    public function find(array $graph): array
    {
        $cycles = [];
        $done = [];

        foreach ($graph as $root => $_) {
            if (isset($done[$root])) {
                continue;
            }

            // The nodes from the root to the current node, and the position of each one.
            $path = [(string) $root];
            $positions = [$root => 0];
            // For each node of the path: the nodes that it points to, and the next one to visit.
            $targets = [array_keys($graph[$root])];
            $cursors = [0];
            $depth = 0;

            while ($depth >= 0) {
                $node = $path[$depth];

                if (!isset($targets[$depth][$cursors[$depth]])) {
                    $done[$node] = true;
                    unset($positions[$node], $path[$depth], $targets[$depth], $cursors[$depth]);
                    --$depth;

                    continue;
                }

                $next = $targets[$depth][$cursors[$depth]++];

                if (isset($positions[$next])) {
                    $cycle = self::normalize(\array_slice($path, $positions[$next]));
                    $cycles[implode(' -> ', $cycle)] = [...$cycle, $cycle[0]];
                } elseif (!isset($done[$next])) {
                    ++$depth;
                    $path[$depth] = (string) $next;
                    $positions[$next] = $depth;
                    $targets[$depth] = array_keys($graph[$next] ?? []);
                    $cursors[$depth] = 0;
                }
            }
        }

        return array_values($cycles);
    }

    /**
     * Starts a cycle at its first node in alphabetical order, to report it one time only.
     *
     * @param list<string> $cycle
     *
     * @return list<string>
     */
    private static function normalize(array $cycle): array
    {
        $first = 0;
        foreach ($cycle as $i => $name) {
            if ($name < $cycle[$first]) {
                $first = $i;
            }
        }

        return [...\array_slice($cycle, $first), ...\array_slice($cycle, 0, $first)];
    }
}
