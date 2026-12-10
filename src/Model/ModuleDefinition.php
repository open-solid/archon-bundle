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

namespace OpenSolid\ArchonBundle\Model;

/**
 * One declared module.
 */
final readonly class ModuleDefinition
{
    /** @var array<string, true> the full name of each export */
    private array $exportIndex;

    /**
     * @param array<string, bool> $imports module name => transitive
     * @param list<string>        $exports namespaces or classes, relative to the module namespace
     */
    public function __construct(
        public string $name,
        public string $namespace,
        public array $imports = [],
        public array $exports = [],
    ) {
        $index = [];
        foreach ($exports as $export) {
            $index[$namespace.'\\'.$export] = true;
        }
        $this->exportIndex = $index;
    }

    /**
     * Tells if a class is in the namespace of the module.
     */
    public function contains(string $class): bool
    {
        return $class === $this->namespace || str_starts_with($class, $this->namespace.'\\');
    }

    /**
     * Tells if other modules can use a class of the module.
     */
    public function exports(string $class): bool
    {
        if (!$this->exportIndex) {
            return false;
        }

        // An export is longer than the module namespace, thus the search stops there.
        $min = \strlen($this->namespace);

        while (!isset($this->exportIndex[$class])) {
            if (false === ($pos = strrpos($class, '\\')) || $pos <= $min) {
                return false;
            }

            $class = substr($class, 0, $pos);
        }

        return true;
    }
}
