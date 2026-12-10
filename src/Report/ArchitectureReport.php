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
 * The container gets the dependencies and the violations as two packed
 * strings. An application can have many thousands of dependencies, and
 * one array for each of them makes the compiled container large and slow
 * to dump and to load. The report unpacks the strings when the container
 * makes the service, which occurs only for the "debug:architecture" command.
 *
 * @phpstan-import-type ModuleConfig from ArchitectureDefinition
 * @phpstan-import-type ArchitectureConfig from ArchitectureDefinition
 *
 * @phpstan-type DependencyData array{from: string, to: string, source: string, target: string, status: value-of<DependencyStatus>}
 * @phpstan-type ViolationData array{type: value-of<ViolationType>, message: string, source: ?string, target: ?string}
 */
final readonly class ArchitectureReport
{
    private const JSON_FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    public Mode $mode;

    /** @var list<DependencyData> the dependencies between services of different modules */
    public array $dependencies;

    /** @var list<ViolationData> */
    public array $violations;

    /** @var array<string, array<string, true>> module name => the names of the modules that it depends on */
    private array $moduleGraph;

    /**
     * @param array<string, ModuleConfig> $modules
     * @param list<DependencyData>|string $dependencies      a list, or the packed string of createArguments()
     * @param list<ViolationData>|string  $violations        a list, or the packed string of createArguments()
     * @param list<string>                $coveredNamespaces the namespaces in which each service must be in a module
     */
    public function __construct(
        string $mode = Mode::Enforce->value,
        public bool $preventCircularDependencies = false,
        public array $modules = [],
        array|string $dependencies = [],
        array|string $violations = [],
        public array $coveredNamespaces = [],
    ) {
        $this->mode = Mode::from($mode);
        $this->dependencies = \is_string($dependencies) ? self::unpackDependencies($dependencies) : $dependencies;
        $this->violations = \is_string($violations) ? self::unpackViolations($violations) : $violations;

        $graph = [];
        foreach ($this->dependencies as $dependency) {
            $graph[$dependency['from']][$dependency['to']] = true;
        }
        $this->moduleGraph = $graph;
    }

    /**
     * Makes the constructor arguments from the result of an analysis.
     *
     * @param ArchitectureConfig $config
     *
     * @return array{string, bool, array<string, ModuleConfig>, list<DependencyData>|string, list<ViolationData>|string, list<string>}
     */
    public static function createArguments(Mode $mode, array $config, AnalysisResult $result): array
    {
        return [
            $mode->value,
            $config['prevent_circular_dependencies'],
            $config['modules'],
            self::packDependencies($result->dependencies),
            self::packViolations($result->violations),
            $config['covered_namespaces'],
        ];
    }

    /**
     * @return list<string> the names of the modules that the given module depends on
     */
    public function getModuleDependencies(string $module): array
    {
        return array_map(strval(...), array_keys($this->moduleGraph[$module] ?? []));
    }

    /**
     * @return list<DependencyData>
     */
    public function getDependenciesFrom(string $module): array
    {
        if (!isset($this->moduleGraph[$module])) {
            return [];
        }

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

    /**
     * Writes each different string one time, and each dependency as five positions in the list of strings.
     *
     * @param list<Dependency> $dependencies
     *
     * @return list<DependencyData>|string
     */
    private static function packDependencies(array $dependencies): array|string
    {
        if (!$dependencies) {
            return [];
        }

        $positions = [];
        $rows = [];
        foreach ($dependencies as $dependency) {
            $rows[] = $positions[$dependency->from] ??= \count($positions);
            $rows[] = $positions[$dependency->to] ??= \count($positions);
            $rows[] = $positions[$dependency->source] ??= \count($positions);
            $rows[] = $positions[$dependency->target] ??= \count($positions);
            $rows[] = $positions[$dependency->status->value] ??= \count($positions);
        }

        $packed = json_encode([array_map(strval(...), array_keys($positions)), $rows], self::JSON_FLAGS);

        // The JSON format accepts only UTF-8 strings. A list has no such limit.
        return false !== $packed ? $packed : array_map(static fn (Dependency $dependency): array => $dependency->toArray(), $dependencies);
    }

    /**
     * @return list<DependencyData>
     */
    private static function unpackDependencies(string $packed): array
    {
        $data = json_decode($packed, true, 3, \JSON_THROW_ON_ERROR);

        if (!\is_array($data) || !\is_array($strings = $data[0] ?? null) || !\is_array($rows = $data[1] ?? null)) {
            throw new \UnexpectedValueException('The packed dependencies are not valid.');
        }

        $strings = array_filter($strings, is_string(...));
        $rows = array_values(array_filter($rows, is_int(...)));
        $statuses = [];

        $dependencies = [];
        for ($i = 0, $count = \count($rows) - 4; $i < $count; $i += 5) {
            $status = $strings[$rows[$i + 4]] ?? '';

            $dependencies[] = [
                'from' => $strings[$rows[$i]] ?? '',
                'to' => $strings[$rows[$i + 1]] ?? '',
                'source' => $strings[$rows[$i + 2]] ?? '',
                'target' => $strings[$rows[$i + 3]] ?? '',
                'status' => $statuses[$status] ??= DependencyStatus::from($status)->value,
            ];
        }

        return $dependencies;
    }

    /**
     * @param list<Violation> $violations
     *
     * @return list<ViolationData>|string
     */
    private static function packViolations(array $violations): array|string
    {
        if (!$violations) {
            return [];
        }

        $rows = [];
        foreach ($violations as $violation) {
            $rows[] = [$violation->type->value, $violation->message, $violation->source, $violation->target];
        }

        $packed = json_encode($rows, self::JSON_FLAGS);

        return false !== $packed ? $packed : array_map(static fn (Violation $violation): array => $violation->toArray(), $violations);
    }

    /**
     * @return list<ViolationData>
     */
    private static function unpackViolations(string $packed): array
    {
        $rows = json_decode($packed, true, 3, \JSON_THROW_ON_ERROR);

        if (!\is_array($rows)) {
            throw new \UnexpectedValueException('The packed violations are not valid.');
        }

        $violations = [];
        foreach ($rows as $row) {
            if (!\is_array($row) || !\is_string($type = $row[0] ?? null) || !\is_string($message = $row[1] ?? null)) {
                throw new \UnexpectedValueException('The packed violations are not valid.');
            }

            $source = $row[2] ?? null;
            $target = $row[3] ?? null;

            $violations[] = [
                'type' => ViolationType::from($type)->value,
                'message' => $message,
                'source' => \is_string($source) ? $source : null,
                'target' => \is_string($target) ? $target : null,
            ];
        }

        return $violations;
    }
}
