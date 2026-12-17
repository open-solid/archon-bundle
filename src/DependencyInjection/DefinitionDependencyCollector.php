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
 * When a service gets another service through an alias, and the id of the
 * alias is a class or an interface of a layer, the target of the dependency
 * is that type. It is not the class of the service behind the alias. Symfony
 * replaces a reference to an alias with the id of the service before the
 * architecture pass runs. Thus the collector also reads the declared type of
 * the constructor parameter, the method parameter or the property that
 * receives the service.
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
        /** @var array<string, array<string, LayerDefinition>> $contracts service id => type of an alias => the layer of the type */
        $contracts = [];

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

            $aliasIndex ??= self::indexAliases($aliases);
            $declared = [];
            $class = null;

            foreach (self::typedReferences($definition) as [$method, $key, $id]) {
                if (!isset($aliasIndex[$id]) || !($contracts[$id] ??= self::findContracts($aliasIndex[$id], $architecture))) {
                    continue;
                }

                $class ??= $container->getReflectionClass($source, false) ?? false;
                $type = $class ? self::declaredType($class, $method, $key) : null;

                if (null === $type || !isset($contracts[$id][$type])) {
                    continue;
                }

                $declared[$id."\0".$type] = [$id, $type, $contracts[$id][$type]];

                // The class of the service stays a target only when the service has another use.
                if (0 === --$ids[$id]) {
                    unset($ids[$id]);
                }
            }

            foreach ($ids as $id => $_) {
                $target = $targets[$id] ??= $this->resolveTarget((string) $id, $container, $architecture, $definitions, $aliases);

                if (false === $target || ($from === $target[2] && !$from->isolated)) {
                    continue;
                }

                yield new ServiceDependency($source, $target[1], $aliasIndex[$target[0]] ?? []);
            }

            foreach ($declared as [$id, $type, $layer]) {
                if ($from !== $layer || $from->isolated) {
                    yield new ServiceDependency($source, $type, $aliasIndex[$id] ?? []);
                }
            }
        }
    }

    /**
     * Finds the references that a parameter or a property of the service receives directly.
     *
     * The arguments of a service with a factory are parameters of the factory, thus they are not included.
     *
     * @return iterable<array{?string, int|string, string}> the method (null for a property), the parameter or the property, and the referenced id
     */
    private static function typedReferences(Definition $definition): iterable
    {
        if (null === $definition->getFactory()) {
            foreach ($definition->getArguments() as $key => $value) {
                if ($value instanceof Reference) {
                    yield ['__construct', $key, (string) $value];
                }
            }
        }

        foreach ($definition->getMethodCalls() as $call) {
            foreach ($call[1] ?? [] as $key => $value) {
                if ($value instanceof Reference) {
                    yield [$call[0], $key, (string) $value];
                }
            }
        }

        foreach ($definition->getProperties() as $name => $value) {
            if ($value instanceof Reference) {
                yield [null, $name, (string) $value];
            }
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return ?string the class or the interface that the parameter or the property declares
     */
    private static function declaredType(\ReflectionClass $class, ?string $method, int|string $key): ?string
    {
        if (null === $method) {
            $type = \is_string($key) && $class->hasProperty($key) ? $class->getProperty($key)->getType() : null;
        } elseif (!$class->hasMethod($method)) {
            return null;
        } else {
            $parameters = $class->getMethod($method)->getParameters();
            $parameter = null;

            if (\is_int($key)) {
                $last = $parameters ? $parameters[\count($parameters) - 1] : null;
                $parameter = $parameters[$key] ?? ($last?->isVariadic() ? $last : null);
            } else {
                foreach ($parameters as $candidate) {
                    if ($candidate->name === ltrim($key, '$')) {
                        $parameter = $candidate;
                        break;
                    }
                }
            }

            $type = $parameter?->getType();
        }

        return $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }

    /**
     * @param list<string> $aliasIds the ids of the aliases that point to one service
     *
     * @return array<string, LayerDefinition> type => layer, for each alias whose id is a type of a layer
     */
    private static function findContracts(array $aliasIds, ArchitectureDefinition $architecture): array
    {
        $contracts = [];
        foreach ($aliasIds as $aliasId) {
            $type = self::typeOfAlias($aliasId);

            if (null !== $layer = $architecture->layerOf($type)) {
                $contracts[$type] = $layer;
            }
        }

        return $contracts;
    }

    /**
     * An alias of named autowiring has the id "Type $name".
     */
    private static function typeOfAlias(string $aliasId): string
    {
        return false === ($pos = strpos($aliasId, ' $')) ? $aliasId : substr($aliasId, 0, $pos);
    }

    /**
     * @param array<string, int> $ids the ids of the referenced services, each with the number of its references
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
     * @param array<mixed>       $values
     * @param array<string, int> $ids
     */
    private function collectFromValues(array $values, array &$ids, ContainerBuilder $container, Definition $root): void
    {
        foreach ($values as $value) {
            if ($value instanceof Reference) {
                $ids[$id = (string) $value] = ($ids[$id] ?? 0) + 1;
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
     * @param array<string, int> $ids
     */
    private static function collectFromExpression(string $expression, array &$ids, ContainerBuilder $container): void
    {
        if (!class_exists(BaseExpressionLanguage::class)) {
            return;
        }

        $language = new ExpressionLanguage(null, $container->getExpressionLanguageProviders(), static function (string $arg) use (&$ids): string {
            // Only a string literal gives the id of the service.
            if ('""' === substr_replace($arg, '', 1, -1)) {
                $ids[$id = stripcslashes(substr($arg, 1, -1))] = ($ids[$id] ?? 0) + 1;
            }

            return \sprintf('$this->get(%s)', $arg);
        });
        $language->compile($expression, ['this' => 'container', 'args' => 'args']);
    }

    /**
     * @param array<string, Definition> $definitions
     * @param array<string, Alias>      $aliases
     *
     * @return array{string, string, LayerDefinition}|false the service id, the target class and its layer; false when the service does not exist, or the target is in no layer
     */
    private function resolveTarget(string $id, ContainerBuilder $container, ArchitectureDefinition $architecture, array $definitions, array $aliases): array|false
    {
        $referencedId = $id;
        $id = self::resolveAlias($aliases, $id);

        if (!isset($definitions[$id])) {
            return false;
        }

        // The first alias of the chain that is a type of a layer is the dependency that the code declares.
        for ($seen = []; isset($aliases[$referencedId]) && !isset($seen[$referencedId]); $referencedId = (string) $aliases[$referencedId]) {
            $seen[$referencedId] = true;

            if (null !== $layer = $architecture->layerOf($type = self::typeOfAlias($referencedId))) {
                return [$id, $type, $layer];
            }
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
