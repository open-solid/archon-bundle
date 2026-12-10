<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Model;

use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\ModuleDefinition;
use PHPUnit\Framework\TestCase;

final class ArchitectureDefinitionTest extends TestCase
{
    public function testFromArray(): void
    {
        $architecture = ArchitectureDefinition::fromArray([
            'modules' => [
                'Ordering' => ['namespace' => 'App\Ordering', 'imports' => ['Billing' => true], 'exports' => ['Api']],
                'Billing' => ['namespace' => 'App\Billing', 'imports' => [], 'exports' => []],
            ],
            'prevent_circular_dependencies' => true,
            'ignored' => [['App\A', 'App\B']],
            'covered_namespaces' => ['App'],
        ]);

        self::assertSame(['Ordering', 'Billing'], array_keys($architecture->modules));
        self::assertSame('App\Ordering', $architecture->modules['Ordering']->namespace);
        self::assertSame(['Billing' => true], $architecture->modules['Ordering']->imports);
        self::assertSame(['Api'], $architecture->modules['Ordering']->exports);
        self::assertTrue($architecture->preventCircularDependencies);
        self::assertSame([['App\A', 'App\B']], $architecture->ignored);
        self::assertSame(['App'], $architecture->coveredNamespaces);
    }

    public function testModuleOf(): void
    {
        $architecture = new ArchitectureDefinition([
            new ModuleDefinition('Shop', 'App\Shop'),
            new ModuleDefinition('Cart', 'App\Shop\Cart'),
        ]);

        self::assertSame('Shop', $architecture->moduleOf('App\Shop\Product')?->name);
        self::assertSame('Shop', $architecture->moduleOf('App\Shop')?->name);
        self::assertSame('Cart', $architecture->moduleOf('App\Shop\Cart\Item')?->name, 'The longest namespace has priority.');
        self::assertNull($architecture->moduleOf('App\Shopping\Product'));
        self::assertNull($architecture->moduleOf('Other\Product'));
    }

    public function testCanUse(): void
    {
        $architecture = new ArchitectureDefinition([
            new ModuleDefinition('A', 'App\A', ['B' => true, 'E' => false]),
            new ModuleDefinition('B', 'App\B', ['C' => false]),
            new ModuleDefinition('C', 'App\C', ['D' => true]),
            new ModuleDefinition('D', 'App\D', ['A' => true]),
            new ModuleDefinition('E', 'App\E', ['D' => true]),
        ]);

        self::assertTrue($architecture->canUse('A', 'B'), 'A direct import.');
        self::assertTrue($architecture->canUse('A', 'C'), 'An import of a transitive import.');
        self::assertFalse($architecture->canUse('A', 'D'), 'The import of C by B is not transitive.');
        self::assertTrue($architecture->canUse('A', 'E'));
        self::assertFalse($architecture->canUse('B', 'D'));
        self::assertTrue($architecture->canUse('C', 'B'), 'A cycle of transitive imports resolves.');
        self::assertFalse($architecture->canUse('A', 'Unknown'));
        self::assertFalse($architecture->canUse('Unknown', 'A'));
    }

    public function testMustCover(): void
    {
        $architecture = new ArchitectureDefinition(coveredNamespaces: ['App\Module', 'Shop']);

        self::assertTrue($architecture->mustCover('App\Module\Billing\Gateway'));
        self::assertTrue($architecture->mustCover('Shop\Cart'));
        self::assertFalse($architecture->mustCover('App\Kernel'));
        self::assertFalse($architecture->mustCover('App\ModuleExtra\Gateway'));
        self::assertFalse((new ArchitectureDefinition())->mustCover('App\Module\Billing\Gateway'));
    }

    public function testModuleExports(): void
    {
        $module = new ModuleDefinition('Billing', 'App\Billing', [], ['Api', 'Contract\Gateway']);

        self::assertTrue($module->contains('App\Billing\Internal\Gateway'));
        self::assertFalse($module->contains('App\BillingExtra\Gateway'));
        self::assertTrue($module->exports('App\Billing\Api\ChargePayment'));
        self::assertTrue($module->exports('App\Billing\Contract\Gateway'), 'An export can be one class.');
        self::assertFalse($module->exports('App\Billing\Contract\Other'));
        self::assertFalse($module->exports('App\Billing\Internal\Gateway'));
        self::assertFalse($module->exports('App\Other\Api\ChargePayment'));
    }
}
