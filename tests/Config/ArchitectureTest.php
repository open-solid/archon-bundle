<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Config;

use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use PHPUnit\Framework\TestCase;

final class ArchitectureTest extends TestCase
{
    public function testEmptyAllowedLayer(): void
    {
        $this->expectException(InvalidArchitectureException::class);
        $architecture = new Architecture();
        $architecture->layer('Domain')->canUse('\\');
        $architecture->toArray();
    }

    public function testIsolatedLayerWithQualifiedNames(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Application')
            ->canUse(['Domain', '\App\Shared\Core\Domain\\'])
            ->isolated()
            ->canUse('App\Shared\Core\Domain', ['App\Shared\Identity\Domain', 'App\Http'])
            ->layer('Domain')
            ->layer('Presentation')->namespace('App\Http');

        self::assertSame([
            'namespace' => null,
            'can_use' => ['Domain', 'App\Shared\Core\Domain', 'App\Shared\Identity\Domain', 'App\Http'],
            'isolated' => true,
        ], $architecture->toArray()['layers']['Application']);
    }

    public function testUnknownQualifiedLayer(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Domain')->isolated()->canUse(['App\Shared\Core\Domian']);

        $this->expectException(InvalidArchitectureException::class);
        $architecture->toArray();
    }

    public function testFluentDeclaration(): void
    {
        $architecture = new Architecture();
        $result = $architecture
            ->layer('Infrastructure')->canUse('Application', 'Domain')->canUse('Domain')
            ->layer('Application')->canUse('Domain')
            ->layer('Domain')->namespace('\App\Model\\')
            ->preventCircularDependencies()
        ;

        self::assertSame($architecture, $result);
        self::assertSame([
            'layers' => [
                'Infrastructure' => ['namespace' => null, 'can_use' => ['Application', 'Domain'], 'isolated' => false],
                'Application' => ['namespace' => null, 'can_use' => ['Domain'], 'isolated' => false],
                'Domain' => ['namespace' => 'App\Model', 'can_use' => [], 'isolated' => false],
            ],
            'prevent_circular_dependencies' => true,
            'ignored' => [],
            'covered_namespaces' => [],
        ], $architecture->toArray());
    }

    public function testIgnoredDependencies(): void
    {
        $architecture = new Architecture();
        $result = $architecture
            ->layer('Billing')->namespace('App\Layer\Billing')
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
            ->layer('Billing')->namespace('App\Layer\Billing')
            ->preventUncoveredServices('\App\Layer\\', 'Shop')
            ->preventUncoveredServices('Shop')
        ;

        self::assertSame($architecture, $result);
        self::assertSame(['App\Layer', 'Shop'], $architecture->toArray()['covered_namespaces']);
    }

    public function testPreventUncoveredServicesWithEmptyNamespace(): void
    {
        $architecture = new Architecture();

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('A namespace for the uncovered services check cannot be empty.');

        $architecture->preventUncoveredServices('\\');
    }

    public function testDuplicateLayer(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Billing');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Layer "Billing" is already defined.');

        $architecture->layer('Billing');
    }

    public function testEmptyLayerName(): void
    {
        $this->expectException(InvalidArchitectureException::class);
        (new Architecture())->layer('');
    }

    public function testUnknownReference(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Ordering')->namespace('App\Ordering')->canUse('Billing');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Layer "Ordering" references the unknown layer "Billing".');

        $architecture->toArray();
    }

    public function testSelfReference(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Ordering')->namespace('App\Ordering')->canUse('Ordering');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Layer "Ordering" cannot reference itself.');

        $architecture->toArray();
    }

    public function testSharedNamespace(): void
    {
        $architecture = new Architecture();
        $architecture
            ->layer('Ordering')->namespace('App\Shop')
            ->layer('Billing')->namespace('App\Shop');

        $this->expectException(InvalidArchitectureException::class);
        $this->expectExceptionMessageIsOrContains('Layers "Ordering" and "Billing" use the same namespace "App\Shop".');

        $architecture->toArray();
    }
}
