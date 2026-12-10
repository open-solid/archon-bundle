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
 * The declared architecture: the modules and the rules between them.
 *
 * @phpstan-type ModuleConfig array{namespace: string, imports: array<string, bool>, exports: list<string>}
 * @phpstan-type ArchitectureConfig array{modules: array<string, ModuleConfig>, prevent_circular_dependencies: bool, ignored: list<array{string, string}>, covered_namespaces: list<string>}
 */
final class ArchitectureDefinition
{
    /** @var array<string, ModuleDefinition> */
    public readonly array $modules;

    /** @var array<string, ModuleDefinition> namespace => module */
    private readonly array $modulesByNamespace;

    /** @var array<string, true> */
    private readonly array $coveredIndex;

    /** @var array<string, ModuleDefinition|false> namespace of a class => the module that owns it */
    private array $owners = [];

    /** @var array<string, bool> namespace of a class => its classes must be in a module */
    private array $covered = [];

    /** @var array<string, array<string, true>> module name => names of the modules that it can use */
    private array $usableModules = [];

    /**
     * @param iterable<ModuleDefinition>  $modules
     * @param list<array{string, string}> $ignored           the accepted violations, each as a source class and a target class
     * @param list<string>                $coveredNamespaces the namespaces in which each service must be in a module
     */
    public function __construct(
        iterable $modules = [],
        public readonly bool $preventCircularDependencies = false,
        public readonly array $ignored = [],
        public readonly array $coveredNamespaces = [],
    ) {
        $byName = [];
        foreach ($modules as $module) {
            $byName[$module->name] = $module;
        }
        $this->modules = $byName;

        $byNamespace = [];
        foreach ($byName as $module) {
            $byNamespace[$module->namespace] ??= $module;
        }
        $this->modulesByNamespace = $byNamespace;

        $this->coveredIndex = array_fill_keys($coveredNamespaces, true);
    }

    /**
     * @param ArchitectureConfig $config
     */
    public static function fromArray(array $config): self
    {
        $modules = [];
        foreach ($config['modules'] as $name => $module) {
            $modules[] = new ModuleDefinition((string) $name, $module['namespace'], $module['imports'], $module['exports']);
        }

        return new self($modules, $config['prevent_circular_dependencies'], $config['ignored'], $config['covered_namespaces']);
    }

    /**
     * Finds the module that owns a class. The module with the longest namespace has priority.
     */
    public function moduleOf(string $class): ?ModuleDefinition
    {
        if (isset($this->modulesByNamespace[$class])) {
            return $this->modulesByNamespace[$class];
        }

        if (false === $pos = strrpos($class, '\\')) {
            return null;
        }

        // The classes of one namespace have the same module, thus one search is sufficient for all of them.
        $namespace = substr($class, 0, $pos);

        return ($this->owners[$namespace] ??= self::findByNamespace($namespace, $this->modulesByNamespace) ?? false) ?: null;
    }

    /**
     * Tells if a class must be in a module.
     */
    public function mustCover(string $class): bool
    {
        if (!$this->coveredIndex) {
            return false;
        }

        if (isset($this->coveredIndex[$class])) {
            return true;
        }

        if (false === $pos = strrpos($class, '\\')) {
            return false;
        }

        $namespace = substr($class, 0, $pos);

        return $this->covered[$namespace] ??= null !== self::findByNamespace($namespace, $this->coveredIndex);
    }

    /**
     * Tells if a module can use another module, through a direct or a transitive import.
     */
    public function canUse(string $module, string $other): bool
    {
        return isset(($this->usableModules[$module] ??= $this->resolveUsableModules($module))[$other]);
    }

    /**
     * Finds the entry of a namespace or of its nearest parent namespace.
     *
     * The search examines one array key for each level of the namespace.
     * The number of entries has no effect on the search time.
     *
     * @template T
     *
     * @param array<string, T> $index namespace => entry
     *
     * @return T|null
     */
    private static function findByNamespace(string $namespace, array $index): mixed
    {
        while (!isset($index[$namespace])) {
            if (false === $pos = strrpos($namespace, '\\')) {
                return null;
            }

            $namespace = substr($namespace, 0, $pos);
        }

        return $index[$namespace];
    }

    /**
     * Finds the modules that a module can use: its imports, and the
     * modules that each transitive import can use.
     *
     * The search visits each module one time only, thus the number of
     * import paths between two modules has no effect on the search time.
     *
     * @return array<string, true>
     */
    private function resolveUsableModules(string $name): array
    {
        $usable = [];
        $visited = [$name => true];
        $queue = [$name];

        while (null !== $current = array_pop($queue)) {
            foreach ($this->modules[$current]->imports ?? [] as $import => $transitive) {
                $import = (string) $import;
                $usable[$import] = true;

                if ($transitive && !isset($visited[$import]) && isset($this->modules[$import])) {
                    $visited[$import] = true;
                    $queue[] = $import;
                }
            }
        }

        return $usable;
    }
}
