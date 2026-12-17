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

use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\LayerDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\Argument\ArgumentInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ExpressionLanguage;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage as BaseExpressionLanguage;

/**
 * Reads the dependencies from the service definitions.
 *
 * It finds the references in the factory, the arguments, the properties,
 * the method calls and the configurator of a service. This includes the
 * references in inline services, in lazy arguments and in expressions.
 *
 * It reads only the services of the layers. Thus the services of the
 * vendor packages, which are the larger part of a container, add almost
 * no time. It does not use the service reference graph of Symfony, which
 * makes one object for each service and for each reference of the container.
 */
final readonly class DefinitionDependencyCollector implements DependencyCollectorInterface
{
    public function __construct(
        private ServiceClassResolver $classResolver = new ServiceClassResolver(),
    ) {
    }

    public function collect(ContainerBuilder $container, ArchitectureDefinition $architecture): iterable
    {
        $definitions = $container->getDefinitions();
        $aliases = $container->getAliases();
        $aliasIndex = null;
        /** @var array<string, array{string, string, LayerDefinition}|false> $targets referenced id => service id, class and layer */
        $targets = [];

        foreach ($definitions as $definition) {
            if ($definition->isAbstract() || $definition->isSynthetic() || $definition->hasTag('container.excluded')) {
                continue;
            }

            if (null === $source = $this->classResolver->resolve($container, $definition)) {
                continue;
            }

            if (null === $from = $architecture->layerOf($source)) {
                continue;
            }

            $ids = [];
            $this->collectFromDefinition($definition, $ids, $container);

            foreach ($ids as $id => $_) {
                $target = $targets[$id] ??= $this->resolveTarget((string) $id, $container, $architecture, $definitions, $aliases);

                if (false === $target || ($from === $target[2] && !$from->isolated)) {
                    continue;
                }

                $aliasIndex ??= self::indexAliases($aliases);

                yield new ServiceDependency($source, $target[1], $aliasIndex[$target[0]] ?? []);
            }
        }
    }

    /**
     * @param array<string, true> $ids the ids of the referenced services
     */
    private function collectFromDefinition(Definition $definition, array &$ids, ContainerBuilder $container, ?Definition $root = null): void
    {
        if ($definition === $root) {
            return;
        }

        $root ??= $definition;
        $factory = $definition->getFactory();

        if (\is_array($factory)) {
            $this->collectFromValues($factory, $ids, $container, $root);
        } elseif (\is_string($factory) && str_starts_with($factory, '@=')) {
            self::collectFromExpression(substr($factory, 2), $ids, $container);
        }

        if ($arguments = $definition->getArguments()) {
            $this->collectFromValues($arguments, $ids, $container, $root);
        }

        if ($properties = $definition->getProperties()) {
            $this->collectFromValues($properties, $ids, $container, $root);
        }

        if ($calls = $definition->getMethodCalls()) {
            $this->collectFromValues($calls, $ids, $container, $root);
        }

        if (\is_array($configurator = $definition->getConfigurator())) {
            $this->collectFromValues($configurator, $ids, $container, $root);
        }
    }

    /**
     * @param array<mixed>        $values
     * @param array<string, true> $ids
     */
    private function collectFromValues(array $values, array &$ids, ContainerBuilder $container, Definition $root): void
    {
        foreach ($values as $value) {
            if ($value instanceof Reference) {
                $ids[(string) $value] = true;
            } elseif (\is_array($value)) {
                $this->collectFromValues($value, $ids, $container, $root);
            } elseif (!\is_object($value)) {
                continue;
            } elseif ($value instanceof Definition) {
                $this->collectFromDefinition($value, $ids, $container, $root);
            } elseif ($value instanceof ArgumentInterface) {
                $this->collectFromValues($value->getValues(), $ids, $container, $root);
            } elseif ($value instanceof Expression) {
                self::collectFromExpression((string) $value, $ids, $container);
            }
        }
    }

    /**
     * Finds the services that an expression gets with the "service()" function.
     *
     * @param array<string, true> $ids
     */
    private static function collectFromExpression(string $expression, array &$ids, ContainerBuilder $container): void
    {
        if (!class_exists(BaseExpressionLanguage::class)) {
            return;
        }

        $language = new ExpressionLanguage(null, $container->getExpressionLanguageProviders(), static function (string $arg) use (&$ids): string {
            // Only a string literal gives the id of the service.
            if ('""' === substr_replace($arg, '', 1, -1)) {
                $ids[stripcslashes(substr($arg, 1, -1))] = true;
            }

            return \sprintf('$this->get(%s)', $arg);
        });
        $language->compile($expression, ['this' => 'container', 'args' => 'args']);
    }

    /**
     * @param array<string, Definition> $definitions
     * @param array<string, Alias>      $aliases
     *
     * @return array{string, string, LayerDefinition}|false false when the service does not exist, or it is in no layer
     */
    private function resolveTarget(string $id, ContainerBuilder $container, ArchitectureDefinition $architecture, array $definitions, array $aliases): array|false
    {
        $id = self::resolveAlias($aliases, $id);

        if (!isset($definitions[$id])) {
            return false;
        }

        if (null === $class = $this->classResolver->resolve($container, $definitions[$id])) {
            return false;
        }

        if (null === $layer = $architecture->layerOf($class)) {
            return false;
        }

        return [$id, $class, $layer];
    }

    /**
     * @param array<string, Alias> $aliases
     *
     * @return array<string, list<string>> service id => the ids of the aliases that point to it
     */
    private static function indexAliases(array $aliases): array
    {
        $index = [];
        foreach ($aliases as $aliasId => $_) {
            $index[self::resolveAlias($aliases, (string) $aliasId)][] = (string) $aliasId;
        }

        return $index;
    }

    /**
     * @param array<string, Alias> $aliases
     */
    private static function resolveAlias(array $aliases, string $id): string
    {
        if (!isset($aliases[$id])) {
            return $id;
        }

        $seen = [];
        do {
            $seen[$id] = true;
            $id = (string) $aliases[$id];
        } while (isset($aliases[$id]) && !isset($seen[$id]));

        return $id;
    }
}
