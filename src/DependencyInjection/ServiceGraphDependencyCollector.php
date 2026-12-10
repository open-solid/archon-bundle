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

namespace OpenSolid\ArchonBundle\DependencyInjection;

use OpenSolid\ArchonBundle\Model\ServiceDependency;
use Symfony\Component\DependencyInjection\Compiler\AnalyzeServiceReferencesPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Reads the dependencies from the service reference graph of Symfony.
 *
 * The graph includes constructor arguments, method calls and properties.
 */
final class ServiceGraphDependencyCollector implements DependencyCollectorInterface
{
    public function collect(ContainerBuilder $container): iterable
    {
        (new AnalyzeServiceReferencesPass())->process($container);
        $graph = $container->getCompiler()->getServiceReferenceGraph();

        $aliases = [];
        foreach ($container->getAliases() as $aliasId => $alias) {
            $aliases[$this->resolveAlias($container, $aliasId)][] = $aliasId;
        }

        foreach ($graph->getNodes() as $node) {
            $sourceId = $node->getId();

            if (!$container->hasDefinition($sourceId) || $container->getDefinition($sourceId)->isAbstract()) {
                continue;
            }

            if (null === $source = $this->classOf($container, $sourceId)) {
                continue;
            }

            foreach ($node->getOutEdges() as $edge) {
                $targetId = $this->resolveAlias($container, $edge->getDestNode()->getId());

                if (!$container->hasDefinition($targetId)) {
                    continue;
                }

                if (null === $target = $this->classOf($container, $targetId)) {
                    continue;
                }

                yield new ServiceDependency($source, $target, $aliases[$targetId] ?? []);
            }
        }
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
}
