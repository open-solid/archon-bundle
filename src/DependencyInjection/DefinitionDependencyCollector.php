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
use Symfony\Component\DependencyInjection\Argument\LazyProxyArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
 * The target of a dependency is the type that the code declares, when that
 * type is in a layer. It is not the class of the service that the container
 * injects. Thus a service can use an interface of a permitted layer, although
 * the implementation is in another layer. Symfony replaces a reference to an
 * alias with the id of the service before the architecture pass runs, so the
 * collector reads the declared type from the constructor parameter, the
 * parameter of a method or of a static factory, or the property that receives
 * the service. A service id in an "Autowire" attribute is a declared type too.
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
        /** @var array<string, \ReflectionClass<object>|false> $classes */
        $classes = [];

        foreach ($definitions as $serviceId => $definition) {
            // The lazy proxy that Symfony makes for a lazy argument is not a service of the application.
            if ('current' === $definition->getFactory() && str_starts_with((string) $serviceId, '.lazy.')) {
                continue;
            }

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

            foreach (self::injections($definition, $source) as [$owner, $method, $key, $id, $direct]) {
                $classes[$owner] ??= self::reflect($container, $owner);

                if (!$classes[$owner] || null === $type = self::declaredType($classes[$owner], $method, $key, $direct, $architecture)) {
                    continue;
                }

                if (null === $layer = $architecture->layerOf($type)) {
                    continue;
                }

                $target = $targets[$id] ??= $this->resolveTarget($id, $container, $architecture, $definitions, $aliases);

                // The code declares the class of the service itself.
                if (false !== $target && $type === $target[1]) {
                    continue;
                }

                $targetId = false !== $target ? $target[0] : self::resolveAlias($aliases, $id);
                $declared[$targetId."\0".$type] = [$targetId, $type, $layer];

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
     * Finds the services that a parameter or a property receives.
     *
     * @return iterable<array{string, ?string, int|string, string, bool}> the class and the method (null for a property) that declare the parameter,
     *                                                                    the parameter or the property, the referenced id, and false for a service closure
     */
    private static function injections(Definition $definition, string $source): iterable
    {
        $factory = $definition->getFactory();
        $constructor = match (true) {
            null === $factory => [$source, '__construct'],
            // The parameters of a static factory declare the types. A factory service or an expression does not.
            \is_array($factory) && \is_string($factory[1] ?? null) && (null === $factory[0] || \is_string($factory[0])) => [ltrim($factory[0] ?? $source, '\\'), $factory[1]],
            default => null,
        };

        if (null !== $constructor) {
            foreach ($definition->getArguments() as $key => $value) {
                foreach (self::injectedIds($value) as $id) {
                    yield [$constructor[0], $constructor[1], $key, $id, !$value instanceof ServiceClosureArgument];
                }
            }
        }

        foreach ($definition->getMethodCalls() as $call) {
            if (!\is_array($call) || !\is_string($method = $call[0] ?? null) || !\is_array($arguments = $call[1] ?? null)) {
                continue;
            }

            foreach ($arguments as $key => $value) {
                foreach (self::injectedIds($value) as $id) {
                    yield [$source, $method, $key, $id, !$value instanceof ServiceClosureArgument];
                }
            }
        }

        foreach ($definition->getProperties() as $name => $value) {
            if ($value instanceof Reference) {
                yield [$source, null, $name, (string) $value, true];
            }
        }
    }

    /**
     * Symfony 8.2 keeps a lazy argument as a LazyProxyArgument. Its values are
     * the service and, after Symfony resolves it, the proxy of the service.
     *
     * @return list<string> the id of a reference, or the ids of the references of a service closure or of a lazy argument
     */
    private static function injectedIds(mixed $value): array
    {
        if ($value instanceof Reference) {
            return [(string) $value];
        }

        if (!$value instanceof ServiceClosureArgument && !$value instanceof LazyProxyArgument) {
            return [];
        }

        $ids = [];
        foreach ($value->getValues() as $reference) {
            if ($reference instanceof Reference) {
                $ids[] = (string) $reference;
            }
        }

        return $ids;
    }

    /**
     * A class that PHP cannot load has no declared types.
     *
     * @return \ReflectionClass<object>|false
     */
    private static function reflect(ContainerBuilder $container, string $class): \ReflectionClass|false
    {
        try {
            return $container->getReflectionClass($class, false) ?? false;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Finds the type that the code declares for an injected service.
     *
     * A service id in an "Autowire" attribute that is a type of a layer comes first:
     * the code names it. Then comes the type of the parameter or of the property.
     * A service closure has only the attribute, because its parameter is a closure.
     *
     * @param \ReflectionClass<object> $class
     */
    private static function declaredType(\ReflectionClass $class, ?string $method, int|string $key, bool $direct, ArchitectureDefinition $architecture): ?string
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

            if (null === $parameter) {
                return null;
            }

            if (null !== ($id = self::autowiredId($parameter)) && null !== $architecture->layerOf($named = self::typeOfAlias($id))) {
                return $named;
            }

            $type = $parameter->getType();
        }

        return $direct && $type instanceof \ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }

    /**
     * @return ?string the service id that an "Autowire" attribute of the parameter names
     */
    private static function autowiredId(\ReflectionParameter $parameter): ?string
    {
        foreach ($parameter->getAttributes(Autowire::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            try {
                $value = $attribute->newInstance()->value;
            } catch (\Throwable) {
                continue;
            }

            if ($ids = self::injectedIds($value)) {
                return $ids[0];
            }
        }

        return null;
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
