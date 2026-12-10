<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\DependencyInjection\Compiler;

use OpenSolid\ArchonBundle\Architecture;
use OpenSolid\ArchonBundle\ArchitectureReport;
use OpenSolid\ArchonBundle\Exception\ArchitectureViolationException;
use OpenSolid\ArchonBundle\Mode;
use Symfony\Component\DependencyInjection\Compiler\AnalyzeServiceReferencesPass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Checks the service graph against the declared architecture.
 *
 * Register this pass with PassConfig::TYPE_BEFORE_REMOVING. At that step
 * autowiring is complete, and unused services are still in the container.
 *
 * @phpstan-import-type ModuleConfig from ArchitectureReport
 * @phpstan-import-type Dependency from ArchitectureReport
 * @phpstan-import-type Violation from ArchitectureReport
 */
final class ArchitecturePass implements CompilerPassInterface
{
    public const ARCHITECTURE_PARAMETER = '.archon.architecture';
    public const MODE_PARAMETER = '.archon.mode';
    public const REPORT_SERVICE = 'archon.report';

    /** @var array<string, ModuleConfig> */
    private array $modules = [];
    /** @var array<string, string> namespace => module name, longest namespace first */
    private array $namespaces = [];

    public function __construct(
        private readonly ?Architecture $architecture = null,
        private readonly ?Mode $mode = null,
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        if (null !== $this->architecture) {
            $config = $this->architecture->toArray();
        } elseif ($container->hasParameter(self::ARCHITECTURE_PARAMETER)) {
            /** @var array{modules: array<string, ModuleConfig>, prevent_circular_dependencies: bool, ignored: list<array{string, string}>} $config */
            $config = $container->getParameter(self::ARCHITECTURE_PARAMETER);
        } else {
            return;
        }

        $mode = $this->mode;
        if (null === $mode && $container->hasParameter(self::MODE_PARAMETER)) {
            $mode = Mode::from((string) $container->getParameter(self::MODE_PARAMETER));
        }
        $mode ??= Mode::Enforce;

        $this->modules = $config['modules'];
        $this->namespaces = [];
        foreach ($this->modules as $name => $module) {
            $this->namespaces[$module['namespace']] = $name;
        }
        uksort($this->namespaces, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        $ignored = [];
        foreach ($config['ignored'] as [$source, $target]) {
            $ignored[$source."\0".$target] = [$source, $target];
        }

        $dependencies = $this->collectDependencies($container, $ignored);
        $violations = [];
        $moduleGraph = [];

        foreach ($dependencies as $key => $dependency) {
            if (ArchitectureReport::STATUS_IGNORED === $dependency['status']) {
                // A dependency that the baseline accepts is not part of a cycle.
                unset($ignored[$key]);
            } else {
                $moduleGraph[$dependency['from']][$dependency['to']] = true;
            }

            if (ArchitectureReport::STATUS_VIOLATION === $dependency['status']) {
                $violations[] = [
                    'type' => ArchitectureReport::TYPE_DEPENDENCY,
                    'message' => \sprintf('"%s" cannot depend on "%s": %s.', $dependency['source'], $dependency['target'], $dependency['reason']),
                    'source' => $dependency['source'],
                    'target' => $dependency['target'],
                ];
            }
        }

        if ($config['prevent_circular_dependencies']) {
            foreach ($this->findCycles($moduleGraph) as $cycle) {
                $violations[] = [
                    'type' => ArchitectureReport::TYPE_CYCLE,
                    'message' => \sprintf('Circular dependency between modules: %s.', implode(' -> ', $cycle)),
                    'source' => null,
                    'target' => null,
                ];
            }
        }

        // The entries that remain did not agree with a violation.
        foreach ($ignored as [$source, $target]) {
            $violations[] = [
                'type' => ArchitectureReport::TYPE_STALE_IGNORE,
                'message' => \sprintf('The ignored dependency of "%s" on "%s" is not a violation. Remove it from the baseline.', $source, $target),
                'source' => $source,
                'target' => $target,
            ];
        }

        if ($container->hasDefinition(self::REPORT_SERVICE)) {
            $container->getDefinition(self::REPORT_SERVICE)->setArguments([
                $mode->value,
                $config['prevent_circular_dependencies'],
                $this->modules,
                array_map(static function (array $dependency): array {
                    unset($dependency['reason']);

                    return $dependency;
                }, array_values($dependencies)),
                $violations,
            ]);
        }

        if (!$violations) {
            return;
        }

        $messages = array_column($violations, 'message');

        if (Mode::Enforce === $mode) {
            throw new ArchitectureViolationException($messages);
        }

        foreach ($messages as $message) {
            $container->log($this, 'Architecture violation: '.$message);
        }
    }

    /**
     * Finds the dependencies between services of different modules.
     *
     * @param array<string, array{string, string}> $ignored
     *
     * @return array<string, array{from: string, to: string, source: string, target: string, status: 'allowed'|'ignored'|'violation', reason: ?string}>
     */
    private function collectDependencies(ContainerBuilder $container, array $ignored): array
    {
        if (!$this->modules) {
            return [];
        }

        (new AnalyzeServiceReferencesPass())->process($container);
        $graph = $container->getCompiler()->getServiceReferenceGraph();

        $aliases = [];
        foreach ($container->getAliases() as $aliasId => $alias) {
            $aliases[$this->resolveAlias($container, $aliasId)][] = $aliasId;
        }

        $dependencies = [];

        foreach ($graph->getNodes() as $node) {
            $sourceId = $node->getId();

            if (!$container->hasDefinition($sourceId) || $container->getDefinition($sourceId)->isAbstract()) {
                continue;
            }

            $source = $this->classOf($container, $sourceId);
            $from = null === $source ? null : $this->moduleOf($source);

            if (null === $source || null === $from) {
                continue;
            }

            foreach ($node->getOutEdges() as $edge) {
                $targetId = $this->resolveAlias($container, $edge->getDestNode()->getId());

                if (!$container->hasDefinition($targetId)) {
                    continue;
                }

                $target = $this->classOf($container, $targetId);
                $to = null === $target ? null : $this->moduleOf($target);

                if (null === $target || null === $to || $from === $to) {
                    continue;
                }

                $reason = null;
                if (!\in_array($to, $this->modules[$from]['imports'], true)) {
                    $reason = \sprintf('module "%s" does not import module "%s"', $from, $to);
                } elseif (!$this->isExported($to, $target, $aliases[$targetId] ?? [])) {
                    $reason = \sprintf('module "%s" does not export it', $to);
                }

                $key = $source."\0".$target;
                $dependencies[$key] = [
                    'from' => $from,
                    'to' => $to,
                    'source' => $source,
                    'target' => $target,
                    'status' => match (true) {
                        null === $reason => ArchitectureReport::STATUS_ALLOWED,
                        isset($ignored[$key]) => ArchitectureReport::STATUS_IGNORED,
                        default => ArchitectureReport::STATUS_VIOLATION,
                    },
                    'reason' => $reason,
                ];
            }
        }

        return $dependencies;
    }

    private function resolveAlias(ContainerBuilder $container, string $id): string
    {
        $seen = [];
        while ($container->hasAlias($id) && !isset($seen[$id])) {
            $seen[$id] = true;
            $id = (string) $container->getAlias($id);
        }

        return $id;
    }

    private function classOf(ContainerBuilder $container, string $id): ?string
    {
        $class = $container->getDefinition($id)->getClass();

        if (null === $class) {
            return null;
        }

        $class = $container->getParameterBag()->resolveValue($class);

        return \is_string($class) ? ltrim($class, '\\') : null;
    }

    private function moduleOf(string $class): ?string
    {
        foreach ($this->namespaces as $namespace => $module) {
            if ($this->isInNamespace($class, $namespace)) {
                return $module;
            }
        }

        return null;
    }

    /**
     * A service is exported when its class is in an exported namespace,
     * or when an alias in an exported namespace points to it.
     *
     * @param list<string> $aliasIds
     */
    private function isExported(string $module, string $class, array $aliasIds): bool
    {
        foreach ([$class, ...$aliasIds] as $name) {
            if ($this->moduleOf($name) !== $module) {
                continue;
            }

            foreach ($this->modules[$module]['exports'] as $export) {
                if ($this->isInNamespace($name, $this->modules[$module]['namespace'].'\\'.$export)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isInNamespace(string $class, string $namespace): bool
    {
        return $class === $namespace || str_starts_with($class, $namespace.'\\');
    }

    /**
     * @param array<string, array<string, true>> $graph
     *
     * @return list<list<string>>
     */
    private function findCycles(array $graph): array
    {
        $cycles = [];
        $done = [];

        $visit = static function (string $module, array $path) use (&$visit, &$cycles, &$done, $graph): void {
            if (false !== $start = array_search($module, $path, true)) {
                $cycle = \array_slice($path, $start);
                // Start each cycle at its first module in alphabetical order, to report it one time only.
                $first = array_search(min($cycle), $cycle, true);
                $cycle = [...\array_slice($cycle, $first), ...\array_slice($cycle, 0, $first)];
                $cycles[implode(' -> ', $cycle)] = [...$cycle, $cycle[0]];

                return;
            }

            if (isset($done[$module])) {
                return;
            }

            $path[] = $module;
            foreach (array_keys($graph[$module] ?? []) as $next) {
                $visit((string) $next, $path);
            }
            $done[$module] = true;
        };

        foreach (array_keys($graph) as $module) {
            $visit((string) $module, []);
        }

        return array_values($cycles);
    }
}
