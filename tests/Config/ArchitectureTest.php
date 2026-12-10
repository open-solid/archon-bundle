<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Config;

use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use PHPUnit\Framework\TestCase;

final class ArchitectureTest extends TestCase
{
    public function testFluentDeclaration(): void
    {
        $architecture = new Architecture();
        $result = $architecture
            ->module('Ordering')
                ->namespace('\App\Module\Ordering\\')
                ->imports('Billing')
                ->imports(['Shipping'], transitive: true)
                ->exports('Api', 'Contract\\')
            ->module('Billing')
                ->namespace('App\Module\Billing')
                ->exports('Api')
            ->module('Shipping')
                ->namespace('App\Module\Shipping')
            ->preventCircularDependencies()
        ;

        self::assertSame($architecture, $result);
        self::assertSame([
            'modules' => [
                'Ordering' => [
                    'namespace' => 'App\Module\Ordering',
                    'imports' => ['Billing' => false, 'Shipping' => true],
                    'exports' => ['Api', 'Contract'],
                ],
                'Billing' => [
                    'namespace' => 'App\Module\Billing',
                    'imports' => [],
                    'exports' => ['Api'],
                ],
                'Shipping' => [
                    'namespace' => 'App\Module\Shipping',
                    'imports' => [],
                    'exports' => [],
                ],
            ],
            'prevent_circular_dependencies' => true,
            'ignored' => [],
            'covered_namespaces' => [],
        ], $architecture->toArray());
    }

    public function testModuleIsInternalByDefault(): void
    {
        $architecture = new Architecture();
        $architecture->module('Billing')->namespace('App\Module\Billing');

        self::assertSame([], $architecture->toArray()['modules']['Billing']['exports']);
        self::assertFalse($architecture->toArray()['prevent_circular_dependencies']);
    }

    public function testIgnoredDependencies(): void
    {
        $architecture = new Architecture();
        $result = $architecture
            ->module('Billing')->namespace('App\Module\Billing')
            ->ignore('\App\A', 'App\B')
            ->ignore('App\A', 'App\B')
            ->ignore('App\A', 'App\C')
        ;

        self::assertSame($architecture, $result);
        self::assertSame([['App\A', 'App\B'], ['App\A', 'App\C']], $architecture->toArray()['ignored']);
    }

    public function testPreventUncoveredServices(): void
    {
        $architecture = new Architecture();
        $result = $architecture
            ->module('Billing')->namespace('App\Module\Billing')
            ->preventUncoveredServices('\App\Module\\', 'Shop')
            ->preventUncoveredServices('Shop')
        ;

        self::assertSame($architecture, $result);
        self::assertSame(['App\Module', 'Shop'], $architecture->toArray()['covered_namespaces']);
    }

    public function testPreventUncoveredServicesWithEmptyNamespace(): void
    {
        $architecture = new Architecture();

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('A namespace for the uncovered services check cannot be empty.');

        $architecture->preventUncoveredServices('\\');
    }

    public function testDuplicateModule(): void
    {
        $architecture = new Architecture();
        $architecture->module('Billing');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Module "Billing" is already defined.');

        $architecture->module('Billing');
    }

    public function testMissingNamespace(): void
    {
        $architecture = new Architecture();
        $architecture->module('Billing');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Module "Billing" has no namespace.');

        $architecture->toArray();
    }

    public function testUnknownImport(): void
    {
        $architecture = new Architecture();
        $architecture->module('Ordering')->namespace('App\Ordering')->imports('Billing');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Module "Ordering" imports the unknown module "Billing".');

        $architecture->toArray();
    }

    public function testSelfImport(): void
    {
        $architecture = new Architecture();
        $architecture->module('Ordering')->namespace('App\Ordering')->imports('Ordering');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Module "Ordering" cannot import itself.');

        $architecture->toArray();
    }

    public function testSharedNamespace(): void
    {
        $architecture = new Architecture();
        $architecture
            ->module('Ordering')->namespace('App\Shop')
            ->module('Billing')->namespace('App\Shop');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Modules "Ordering" and "Billing" use the same namespace "App\Shop".');

        $architecture->toArray();
    }
}
