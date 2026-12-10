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

namespace OpenSolid\ArchonBundle\DependencyInjection\Compiler;

use OpenSolid\ArchonBundle\Analysis\ArchitectureAnalyzer;
use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\DependencyInjection\DefinitionDependencyCollector;
use OpenSolid\ArchonBundle\DependencyInjection\DefinitionServiceClassCollector;
use OpenSolid\ArchonBundle\DependencyInjection\DependencyCollectorInterface;
use OpenSolid\ArchonBundle\DependencyInjection\ServiceClassCollectorInterface;
use OpenSolid\ArchonBundle\Exception\ArchitectureViolationException;
use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Checks the service container against the declared architecture.
 *
 * Register this pass with PassConfig::TYPE_BEFORE_REMOVING. At that step
 * autowiring is complete, and unused services are still in the container.
 *
 * @phpstan-import-type ArchitectureConfig from ArchitectureDefinition
 */
final readonly class ArchitecturePass implements CompilerPassInterface
{
    public const ARCHITECTURE_PARAMETER = '.archon.architecture';
    public const MODE_PARAMETER = '.archon.mode';
    public const REPORT_SERVICE = 'archon.report';

    private DependencyCollectorInterface $collector;
    private ServiceClassCollectorInterface $classCollector;
    private ArchitectureAnalyzer $analyzer;

    /**
     * @param ?Architecture $architecture the default is the architecture of the ARCHITECTURE_PARAMETER parameter
     * @param ?Mode         $mode         the default is the mode of the MODE_PARAMETER parameter, then Mode::Enforce
     */
    public function __construct(
        private ?Architecture $architecture = null,
        private ?Mode $mode = null,
        ?DependencyCollectorInterface $collector = null,
        ?ArchitectureAnalyzer $analyzer = null,
        ?ServiceClassCollectorInterface $classCollector = null,
    ) {
        $this->collector = $collector ?? new DefinitionDependencyCollector();
        $this->classCollector = $classCollector ?? new DefinitionServiceClassCollector();
        $this->analyzer = $analyzer ?? new ArchitectureAnalyzer();
    }

    public function process(ContainerBuilder $container): void
    {
        if (null === $config = $this->resolveConfig($container)) {
            return;
        }

        $mode = $this->resolveMode($container);
        $architecture = ArchitectureDefinition::fromArray($config);
        $result = $this->analyzer->analyze(
            $architecture,
            $architecture->modules ? $this->collector->collect($container, $architecture) : [],
            $architecture->coveredNamespaces ? $this->classCollector->collect($container) : [],
        );

        if ($container->hasDefinition(self::REPORT_SERVICE)) {
            // A "%" in a module name or in a class is not the start of a parameter.
            $arguments = $container->getParameterBag()->escapeValue(ArchitectureReport::createArguments($mode, $config, $result));

            if (\is_array($arguments)) {
                $container->getDefinition(self::REPORT_SERVICE)->setArguments($arguments);
            }
        }

        if (!$messages = $result->getViolationMessages()) {
            return;
        }

        if (Mode::Enforce === $mode) {
            throw new ArchitectureViolationException($messages);
        }

        foreach ($messages as $message) {
            $container->log($this, 'Architecture violation: '.$message);
        }
    }

    /**
     * @return ArchitectureConfig|null
     */
    private function resolveConfig(ContainerBuilder $container): ?array
    {
        if (null !== $this->architecture) {
            return $this->architecture->toArray();
        }

        if (!$container->hasParameter(self::ARCHITECTURE_PARAMETER)) {
            return null;
        }

        /** @var ArchitectureConfig $config */
        $config = $container->getParameter(self::ARCHITECTURE_PARAMETER);

        return $config;
    }

    private function resolveMode(ContainerBuilder $container): Mode
    {
        if (null !== $this->mode) {
            return $this->mode;
        }

        if (!$container->hasParameter(self::MODE_PARAMETER)) {
            return Mode::Enforce;
        }

        $mode = $container->getParameter(self::MODE_PARAMETER);

        if (!\is_string($mode) || null === $mode = Mode::tryFrom($mode)) {
            throw new InvalidArchitectureException(\sprintf('The "%s" parameter must be one of: "%s".', self::MODE_PARAMETER, implode('", "', array_column(Mode::cases(), 'value'))));
        }

        return $mode;
    }
}
