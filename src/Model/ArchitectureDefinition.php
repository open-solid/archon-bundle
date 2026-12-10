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
final readonly class ArchitectureDefinition
{
    /** @var array<string, ModuleDefinition> */
    public array $modules;

    /** @var list<ModuleDefinition> the module with the longest namespace first */
    private array $modulesByNamespace;

    /** @var array<string, array<string, true>> module name => names of the modules that it can use */
    private array $usableModules;

    /**
     * @param iterable<ModuleDefinition>  $modules
     * @param list<array{string, string}> $ignored           the accepted violations, each as a source class and a target class
     * @param list<string>                $coveredNamespaces the namespaces in which each service must be in a module
     */
    public function __construct(
        iterable $modules = [],
        public bool $preventCircularDependencies = false,
        public array $ignored = [],
        public array $coveredNamespaces = [],
    ) {
        $byName = [];
        foreach ($modules as $module) {
            $byName[$module->name] = $module;
        }
        $this->modules = $byName;

        $byNamespace = array_values($byName);
        usort($byNamespace, static fn (ModuleDefinition $a, ModuleDefinition $b): int => \strlen($b->namespace) <=> \strlen($a->namespace));
        $this->modulesByNamespace = $byNamespace;

        $usable = [];
        foreach (array_keys($byName) as $name) {
            $usable[$name] = self::resolveImports($byName, (string) $name);
        }
        $this->usableModules = $usable;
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
     * Finds the module that owns a class.
     */
    public function moduleOf(string $class): ?ModuleDefinition
    {
        foreach ($this->modulesByNamespace as $module) {
            if ($module->contains($class)) {
                return $module;
            }
        }

        return null;
    }

    /**
     * Tells if a class must be in a module.
     */
    public function mustCover(string $class): bool
    {
        foreach ($this->coveredNamespaces as $namespace) {
            if ($class === $namespace || str_starts_with($class, $namespace.'\\')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells if a module can use another module, through a direct or a transitive import.
     */
    public function canUse(string $module, string $other): bool
    {
        return isset($this->usableModules[$module][$other]);
    }

    /**
     * Finds the modules that a module can use: its imports, and the
     * modules that each transitive import can use.
     *
     * @param array<string, ModuleDefinition> $modules
     * @param array<string, true>             $visited
     *
     * @return array<string, true>
     */
    private static function resolveImports(array $modules, string $name, array $visited = []): array
    {
        $visited[$name] = true;
        $usable = [];

        foreach ($modules[$name]->imports ?? [] as $import => $transitive) {
            $import = (string) $import;
            $usable[$import] = true;

            if ($transitive && isset($modules[$import]) && !isset($visited[$import])) {
                $usable += self::resolveImports($modules, $import, $visited);
            }
        }

        return $usable;
    }
}
