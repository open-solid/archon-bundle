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
    }

    /**
     * Tells if a class is in the namespace of the module.
     */
    public function contains(string $class): bool
    {
        return self::isInNamespace($class, $this->namespace);
    }

    /**
     * Tells if other modules can use a class of the module.
     */
    public function exports(string $class): bool
    {
        foreach ($this->exports as $export) {
            if (self::isInNamespace($class, $this->namespace.'\\'.$export)) {
                return true;
            }
        }

        return false;
    }

    private static function isInNamespace(string $class, string $namespace): bool
    {
        return $class === $namespace || str_starts_with($class, $namespace.'\\');
    }
}
