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

use OpenSolid\ArchonBundle\Analysis\Rule\DependencyRuleInterface;
use OpenSolid\ArchonBundle\Analysis\Rule\LayerRule;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\Dependency;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\LayerDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;
use OpenSolid\ArchonBundle\Model\Violation;

/**
 * Checks service dependencies against the declared architecture.
 */
final readonly class ArchitectureAnalyzer
{
    /** @var list<DependencyRuleInterface> */
    private array $rules;
    private CycleFinder $cycleFinder;

    /**
     * @param iterable<DependencyRuleInterface>|null $rules the first rule that does not permit a dependency gives the reason
     */
    public function __construct(?iterable $rules = null, ?CycleFinder $cycleFinder = null)
    {
        $this->rules = null === $rules ? [new LayerRule()] : array_values([...$rules]);
        $this->cycleFinder = $cycleFinder ?? new CycleFinder();
    }

    /**
     * @param iterable<ServiceDependency> $serviceDependencies
     * @param iterable<string>            $serviceClasses      the classes to examine for the uncovered services check
     */
    public function analyze(ArchitectureDefinition $architecture, iterable $serviceDependencies, iterable $serviceClasses = []): AnalysisResult
    {
        $baseline = new Baseline($architecture->ignored);
        $dependencies = [];

        foreach ($serviceDependencies as $serviceDependency) {
            if (null === $from = $architecture->layerOf($serviceDependency->source)) {
                continue;
            }

            $to = $architecture->layerOf($serviceDependency->target);

            if (null === $to || ($from === $to && !$from->isolated)) {
                continue;
            }

            $key = $serviceDependency->source."\0".$serviceDependency->target;

            if (isset($dependencies[$key])) {
                continue;
            }

            $reason = $this->findViolationReason($architecture, $from, $to, $serviceDependency);
            if ($from === $to && null === $reason) {
                continue;
            }

            $status = match (true) {
                null === $reason => DependencyStatus::Allowed,
                $baseline->accepts($serviceDependency->source, $serviceDependency->target) => DependencyStatus::Ignored,
                default => DependencyStatus::Violation,
            };

            $dependencies[$key] = new Dependency($from->name, $to->name, $serviceDependency->source, $serviceDependency->target, $status, $reason);
        }

        $dependencies = array_values($dependencies);
        $violations = [];

        foreach ($dependencies as $dependency) {
            if (DependencyStatus::Violation === $dependency->status) {
                $violations[] = Violation::dependency($dependency);
            }
        }

        if ($architecture->preventCircularDependencies) {
            foreach ($this->cycleFinder->find($this->buildLayerGraph($dependencies)) as $cycle) {
                $violations[] = Violation::cycle($cycle);
            }
        }

        foreach ($this->findUncoveredClasses($architecture, $serviceClasses) as $class) {
            $violations[] = Violation::uncovered($class);
        }

        foreach ($baseline->getUnusedEntries() as [$source, $target]) {
            $violations[] = Violation::staleIgnore($source, $target);
        }

        return new AnalysisResult($dependencies, $violations);
    }

    private function findViolationReason(ArchitectureDefinition $architecture, LayerDefinition $from, LayerDefinition $to, ServiceDependency $dependency): ?string
    {
        foreach ($this->rules as $rule) {
            if (null !== $reason = $rule->check($architecture, $from, $to, $dependency)) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * @param iterable<string> $serviceClasses
     *
     * @return list<string>
     */
    private function findUncoveredClasses(ArchitectureDefinition $architecture, iterable $serviceClasses): array
    {
        $uncovered = [];
        foreach ($serviceClasses as $class) {
            if (!isset($uncovered[$class]) && $architecture->mustCover($class) && null === $architecture->layerOf($class)) {
                $uncovered[$class] = true;
            }
        }

        return array_map(strval(...), array_keys($uncovered));
    }

    /**
     * A dependency that the baseline accepts is not part of the graph, thus it is not part of a cycle.
     *
     * @param list<Dependency> $dependencies
     *
     * @return array<string, array<string, true>>
     */
    private function buildLayerGraph(array $dependencies): array
    {
        $graph = [];
        foreach ($dependencies as $dependency) {
            if ($dependency->from !== $dependency->to && DependencyStatus::Ignored !== $dependency->status) {
                $graph[$dependency->from][$dependency->to] = true;
            }
        }

        return $graph;
    }
}
