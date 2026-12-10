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

    public function testCanUseWithManyImportPaths(): void
    {
        // Each module imports the three modules of the next layer. The number of
        // import paths from the first layer to the last layer is 3 to the power of 59.
        $modules = [];
        for ($layer = 0; $layer < 60; ++$layer) {
            for ($i = 0; $i < 3; ++$i) {
                $imports = 59 === $layer ? [] : ['L'.($layer + 1).'M0' => true, 'L'.($layer + 1).'M1' => true, 'L'.($layer + 1).'M2' => true];
                $modules[] = new ModuleDefinition('L'.$layer.'M'.$i, 'App\\L'.$layer.'M'.$i, $imports);
            }
        }

        $architecture = new ArchitectureDefinition($modules);

        self::assertTrue($architecture->canUse('L0M0', 'L59M2'));
        self::assertFalse($architecture->canUse('L59M2', 'L0M0'));
        self::assertFalse($architecture->canUse('L0M0', 'L0M1'));
    }

    public function testModuleOfWithManyModules(): void
    {
        $modules = [];
        for ($i = 0; $i < 500; ++$i) {
            $modules[] = new ModuleDefinition('M'.$i, 'App\\Module'.$i);
        }
        $modules[] = new ModuleDefinition('Deep', 'App\\Module7\\Domain\\Model');
        $modules[] = new ModuleDefinition('Copy', 'App\\Module7');

        $architecture = new ArchitectureDefinition($modules);

        self::assertSame('M7', $architecture->moduleOf('App\\Module7\\Api\\Service')?->name, 'The first module of a namespace has priority.');
        self::assertSame('M7', $architecture->moduleOf('App\\Module7\\Api\\Other')?->name);
        self::assertSame('Deep', $architecture->moduleOf('App\\Module7\\Domain\\Model\\Order\\Line')?->name);
        self::assertSame('M7', $architecture->moduleOf('App\\Module7\\Domain\\Service')?->name);
        self::assertSame('M499', $architecture->moduleOf('App\\Module499\\Service')?->name);
        self::assertNull($architecture->moduleOf('App\\Module500\\Service'));
        self::assertNull($architecture->moduleOf('App\\Module500\\Other'));
        self::assertNull($architecture->moduleOf('Service'));
    }

    public function testMustCover(): void
    {
        $architecture = new ArchitectureDefinition(coveredNamespaces: ['App\Module', 'Shop']);

        self::assertTrue($architecture->mustCover('App\Module\Billing\Gateway'));
        self::assertTrue($architecture->mustCover('Shop\Cart'));
        self::assertFalse($architecture->mustCover('App\Kernel'));
        self::assertFalse($architecture->mustCover('App\ModuleExtra\Gateway'));
        self::assertTrue($architecture->mustCover('App\Module\Billing\Other'));
        self::assertTrue($architecture->mustCover('App\Module'));
        self::assertFalse($architecture->mustCover('Kernel'));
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
        self::assertTrue($module->exports('App\Billing\Api'));
        self::assertTrue($module->exports('App\Billing\Api\Dto\Deep\Money'));
        self::assertFalse($module->exports('App\Billing\ApiExtra\Money'));
        self::assertFalse($module->exports('App\Billing'));
        self::assertFalse($module->exports('Api\ChargePayment'));
        self::assertFalse((new ModuleDefinition('Billing', 'App\Billing'))->exports('App\Billing\Api\ChargePayment'));
    }
}
