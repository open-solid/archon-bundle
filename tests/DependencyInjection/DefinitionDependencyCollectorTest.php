<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\DependencyInjection;

use OpenSolid\ArchonBundle\DependencyInjection\DefinitionDependencyCollector;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\ModuleDefinition;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\ExpressionLanguage\Expression;

final class DefinitionDependencyCollectorTest extends TestCase
{
    public function testReferencesInEachPartOfADefinition(): void
    {
        $container = $this->container('factory', 'argument', 'property', 'call', 'configurator');
        $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->setFactory([new Reference('billing.factory'), 'create'])
            ->addArgument(new Reference('billing.argument'))
            ->setProperty('gateway', new Reference('billing.property'))
            ->addMethodCall('setGateway', [new Reference('billing.call')])
            ->setConfigurator([new Reference('billing.configurator'), 'configure']);

        self::assertSame([
            ['App\Ordering\PlaceOrder', 'App\Billing\Factory'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Argument'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Property'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Call'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Configurator'],
        ], $this->collect($container));
    }

    public function testReferencesInInlineServicesAndLazyArguments(): void
    {
        $container = $this->container('inline', 'closure', 'iterator', 'locator', 'nested');
        $definition = $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->addArgument(new Definition('App\Ordering\Helper', [new Reference('billing.inline')]))
            ->addArgument(new ServiceClosureArgument(new Reference('billing.closure')))
            ->addArgument(new IteratorArgument([new Reference('billing.iterator')]))
            ->addArgument(new ServiceLocatorArgument(['gateway' => new Reference('billing.locator')]))
            ->addArgument(['options' => ['deep' => [new Reference('billing.nested')]]]);
        // An inline service that points back to its owner must not cause an endless search.
        $definition->addMethodCall('setSelf', [new Definition('App\Ordering\Helper', [$definition])]);

        self::assertSame([
            ['App\Ordering\PlaceOrder', 'App\Billing\Inline'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Closure'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Iterator'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Locator'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Nested'],
        ], $this->collect($container));
    }

    public function testReferencesInExpressions(): void
    {
        $container = $this->container('argument', 'factory');
        $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->setFactory('@=service("billing.factory").create()')
            ->addArgument(new Expression('service("billing.argument").getGateway()'));

        self::assertSame([
            ['App\Ordering\PlaceOrder', 'App\Billing\Factory'],
            ['App\Ordering\PlaceOrder', 'App\Billing\Argument'],
        ], $this->collect($container));
    }

    public function testReferenceThroughAliases(): void
    {
        $container = $this->container('gateway');
        $container->setAlias('billing.gateway.default', 'billing.gateway');
        $container->setAlias('App\Billing\Api\GatewayInterface', 'billing.gateway.default');
        $container->setAlias('other.alias', 'billing.other');
        $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->addArgument(new Reference('App\Billing\Api\GatewayInterface'));

        $dependencies = iterator_to_array((new DefinitionDependencyCollector())->collect($container, $this->architecture()), false);

        self::assertCount(1, $dependencies);
        self::assertSame('App\Billing\Gateway', $dependencies[0]->target);
        self::assertSame(['billing.gateway.default', 'App\Billing\Api\GatewayInterface'], $dependencies[0]->targetAliases);
    }

    public function testAliasCycleDoesNotCauseAnEndlessSearch(): void
    {
        $container = $this->container('gateway');
        $container->setAlias('a', 'b');
        $container->setAlias('b', 'a');
        $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->addArgument(new Reference('a'))
            ->addArgument(new Reference('billing.gateway'));

        self::assertSame([['App\Ordering\PlaceOrder', 'App\Billing\Gateway']], $this->collect($container));
    }

    public function testOnlyDependenciesBetweenTwoModulesAreCollected(): void
    {
        $container = $this->container('gateway');
        $container->register('logger', 'Psr\Log\NullLogger')
            ->addArgument(new Reference('billing.gateway'));
        $container->register('ordering.find', 'App\Ordering\FindOrder');
        $container->register('no_class')
            ->addArgument(new Reference('billing.gateway'));
        $container->register('ordering.abstract', 'App\Ordering\AbstractOrder')
            ->setAbstract(true)
            ->addArgument(new Reference('billing.gateway'));
        $container->register('ordering.synthetic', 'App\Ordering\SyntheticOrder')
            ->setSynthetic(true)
            ->addArgument(new Reference('billing.gateway'));
        $container->register('ordering.excluded', 'App\Ordering\ExcludedOrder')
            ->addTag('container.excluded')
            ->addArgument(new Reference('billing.gateway'));
        $container->register('ordering.place', 'App\Ordering\PlaceOrder')
            ->addArgument(new Reference('ordering.find'))
            ->addArgument(new Reference('logger'))
            ->addArgument(new Reference('no_class'))
            ->addArgument(new Reference('missing'))
            ->addArgument(new Reference('billing.gateway'))
            ->addMethodCall('setGateway', [new Reference('billing.gateway')]);

        self::assertSame([['App\Ordering\PlaceOrder', 'App\Billing\Gateway']], $this->collect($container));
    }

    public function testClassWithParameterAndLeadingBackslash(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('ordering.class', 'App\Ordering\PlaceOrder');
        $container->register('billing.gateway', '\App\Billing\Gateway');
        $container->register('ordering.place', '%ordering.class%')
            ->addArgument(new Reference('billing.gateway'));

        self::assertSame([['App\Ordering\PlaceOrder', 'App\Billing\Gateway']], $this->collect($container));
    }

    /**
     * Makes a container with one service of the Billing module for each name.
     */
    private function container(string ...$names): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach ($names as $name) {
            $container->register('billing.'.$name, 'App\Billing\\'.ucfirst($name));
        }

        return $container;
    }

    private function architecture(): ArchitectureDefinition
    {
        return new ArchitectureDefinition([
            new ModuleDefinition('Ordering', 'App\Ordering'),
            new ModuleDefinition('Billing', 'App\Billing'),
        ]);
    }

    /**
     * @return list<array{string, string}> the source class and the target class of each dependency
     */
    private function collect(ContainerBuilder $container): array
    {
        $pairs = [];
        foreach ((new DefinitionDependencyCollector())->collect($container, $this->architecture()) as $dependency) {
            $pairs[] = [$dependency->source, $dependency->target];
        }

        return $pairs;
    }
}
