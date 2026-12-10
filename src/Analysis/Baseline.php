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
 * The accepted violations, and a record of the entries that were used.
 */
final class Baseline
{
    /** @var array<string, array{string, string}> */
    private array $unused = [];

    /**
     * @param list<array{string, string}> $entries each entry is a source class and a target class
     */
    public function __construct(array $entries)
    {
        foreach ($entries as [$source, $target]) {
            $this->unused[$source."\0".$target] = [$source, $target];
        }
    }

    /**
     * Tells if the baseline accepts a violation, and records the use of the entry.
     */
    public function accepts(string $source, string $target): bool
    {
        $key = $source."\0".$target;

        if (!isset($this->unused[$key])) {
            return false;
        }

        unset($this->unused[$key]);

        return true;
    }

    /**
     * @return list<array{string, string}> the entries that accepted no violation
     */
    public function getUnusedEntries(): array
    {
        return array_values($this->unused);
    }
}
