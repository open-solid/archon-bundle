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

namespace OpenSolid\ArchonBundle\Report;

use OpenSolid\ArchonBundle\Analysis\AnalysisResult;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\Dependency;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\Violation;
use OpenSolid\ArchonBundle\Model\ViolationType;

/**
 * The result of the architecture check of the compiled container.
 *
 * The constructor accepts scalars and arrays only, because the report
 * is a service and the container must be able to dump its arguments.
 *
 * @phpstan-import-type ModuleConfig from ArchitectureDefinition
 * @phpstan-import-type ArchitectureConfig from ArchitectureDefinition
 *
 * @phpstan-type DependencyData array{from: string, to: string, source: string, target: string, status: value-of<DependencyStatus>}
 * @phpstan-type ViolationData array{type: value-of<ViolationType>, message: string, source: ?string, target: ?string}
 */
final readonly class ArchitectureReport
{
    public Mode $mode;

    /**
     * @param array<string, ModuleConfig> $modules
     * @param list<DependencyData>        $dependencies      the dependencies between services of different modules
     * @param list<ViolationData>         $violations
     * @param list<string>                $coveredNamespaces the namespaces in which each service must be in a module
     */
    public function __construct(
        string $mode = Mode::Enforce->value,
        public bool $preventCircularDependencies = false,
        public array $modules = [],
        public array $dependencies = [],
        public array $violations = [],
        public array $coveredNamespaces = [],
    ) {
        $this->mode = Mode::from($mode);
    }

    /**
     * Makes the constructor arguments from the result of an analysis.
     *
     * @param ArchitectureConfig $config
     *
     * @return array{string, bool, array<string, ModuleConfig>, list<DependencyData>, list<ViolationData>, list<string>}
     */
    public static function createArguments(Mode $mode, array $config, AnalysisResult $result): array
    {
        return [
            $mode->value,
            $config['prevent_circular_dependencies'],
            $config['modules'],
            array_map(static fn (Dependency $dependency): array => $dependency->toArray(), $result->dependencies),
            array_map(static fn (Violation $violation): array => $violation->toArray(), $result->violations),
            $config['covered_namespaces'],
        ];
    }

    /**
     * @return list<string> the names of the modules that the given module depends on
     */
    public function getModuleDependencies(string $module): array
    {
        $modules = [];
        foreach ($this->dependencies as $dependency) {
            if ($dependency['from'] === $module) {
                $modules[$dependency['to']] = true;
            }
        }

        return array_map(strval(...), array_keys($modules));
    }

    /**
     * @return list<DependencyData>
     */
    public function getDependenciesFrom(string $module): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => $d['from'] === $module));
    }

    /**
     * @return list<DependencyData>
     */
    public function getDependenciesTo(string $module): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => $d['to'] === $module));
    }

    /**
     * @return list<DependencyData> the dependencies that the baseline accepts
     */
    public function getIgnoredDependencies(): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => DependencyStatus::Ignored->value === $d['status']));
    }
}
