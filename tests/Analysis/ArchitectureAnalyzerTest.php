<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Analysis;

use OpenSolid\ArchonBundle\Analysis\ArchitectureAnalyzer;
use OpenSolid\ArchonBundle\Analysis\Rule\DependencyRuleInterface;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\ModuleDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;
use OpenSolid\ArchonBundle\Model\ViolationType;
use PHPUnit\Framework\TestCase;

final class ArchitectureAnalyzerTest extends TestCase
{
    public function testAnalyze(): void
    {
        $result = (new ArchitectureAnalyzer())->analyze($this->architecture(ignored: [['App\Billing\Refund', 'App\Ordering\Api\FindOrder']]), [
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Billing\Api\Charge'),
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Billing\Api\Charge'),
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Ordering\Api\FindOrder'),
            new ServiceDependency('App\Ordering\PlaceOrder', 'Psr\Log\NullLogger'),
            new ServiceDependency('App\Ordering\Legacy', 'App\Billing\Internal\Gateway'),
            new ServiceDependency('App\Ordering\Checkout', 'App\Billing\Internal\Gateway', ['App\Billing\Api\GatewayInterface']),
            new ServiceDependency('App\Billing\Refund', 'App\Ordering\Api\FindOrder'),
        ]);

        self::assertSame([
            ['App\Ordering\PlaceOrder', 'App\Billing\Api\Charge', DependencyStatus::Allowed, null],
            ['App\Ordering\Legacy', 'App\Billing\Internal\Gateway', DependencyStatus::Violation, 'module "Billing" does not export it'],
            ['App\Ordering\Checkout', 'App\Billing\Internal\Gateway', DependencyStatus::Allowed, null],
            ['App\Billing\Refund', 'App\Ordering\Api\FindOrder', DependencyStatus::Ignored, 'module "Billing" does not import module "Ordering"'],
        ], array_map(static fn ($d): array => [$d->source, $d->target, $d->status, $d->reason], $result->dependencies));

        self::assertSame(['"App\Ordering\Legacy" cannot depend on "App\Billing\Internal\Gateway": module "Billing" does not export it.'], $result->getViolationMessages());
        self::assertSame(ViolationType::Dependency, $result->violations[0]->type);
    }

    public function testCycleAndStaleBaselineEntry(): void
    {
        $architecture = $this->architecture(billingImports: ['Ordering' => false], ignored: [['App\A', 'App\B']]);

        $result = (new ArchitectureAnalyzer())->analyze($architecture, [
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Billing\Api\Charge'),
            new ServiceDependency('App\Billing\Refund', 'App\Ordering\Api\FindOrder'),
        ]);

        self::assertSame([ViolationType::Cycle, ViolationType::StaleIgnore], array_map(static fn ($v) => $v->type, $result->violations));
        self::assertSame([
            'Circular dependency between modules: Billing -> Ordering -> Billing.',
            'The ignored dependency of "App\A" on "App\B" is not a violation. Remove it from the baseline.',
        ], $result->getViolationMessages());
    }

    public function testUncoveredServices(): void
    {
        $architecture = new ArchitectureDefinition([new ModuleDefinition('Ordering', 'App\Ordering')], coveredNamespaces: ['App']);

        $result = (new ArchitectureAnalyzer())->analyze($architecture, [], [
            'App\Ordering\PlaceOrder',
            'App\Shared\Clock',
            'App\Shared\Clock',
            'App\Legacy\Mailer',
            'Psr\Log\NullLogger',
        ]);

        self::assertSame([ViolationType::Uncovered, ViolationType::Uncovered], array_map(static fn ($v) => $v->type, $result->violations));
        self::assertSame([
            '"App\Shared\Clock" is in no module. Add its namespace to a module.',
            '"App\Legacy\Mailer" is in no module. Add its namespace to a module.',
        ], $result->getViolationMessages());
        self::assertSame('App\Shared\Clock', $result->violations[0]->source);
    }

    public function testUncoveredServicesArePermittedByDefault(): void
    {
        $result = (new ArchitectureAnalyzer())->analyze($this->architecture(), [], ['App\Shared\Clock']);

        self::assertSame([], $result->violations);
    }

    public function testCustomRules(): void
    {
        $rule = new class implements DependencyRuleInterface {
            public function check(ArchitectureDefinition $architecture, ModuleDefinition $from, ModuleDefinition $to, ServiceDependency $dependency): ?string
            {
                return str_ends_with($dependency->target, 'Charge') ? 'the custom rule does not permit it' : null;
            }
        };

        $result = (new ArchitectureAnalyzer([$rule]))->analyze($this->architecture(), [
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Billing\Api\Charge'),
            new ServiceDependency('App\Ordering\Legacy', 'App\Billing\Internal\Gateway'),
        ]);

        self::assertSame(['"App\Ordering\PlaceOrder" cannot depend on "App\Billing\Api\Charge": the custom rule does not permit it.'], $result->getViolationMessages());
    }

    /**
     * @param array<string, bool>         $billingImports
     * @param list<array{string, string}> $ignored
     */
    private function architecture(array $billingImports = [], array $ignored = []): ArchitectureDefinition
    {
        return new ArchitectureDefinition([
            new ModuleDefinition('Ordering', 'App\Ordering', ['Billing' => false], ['Api']),
            new ModuleDefinition('Billing', 'App\Billing', $billingImports, ['Api']),
        ], true, $ignored);
    }
}
