<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Analysis;

use OpenSolid\ArchonBundle\Analysis\ArchitectureAnalyzer;
use OpenSolid\ArchonBundle\Analysis\Rule\DependencyRuleInterface;
use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\LayerDefinition;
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
            new ServiceDependency('App\Billing\Refund', 'App\Ordering\Api\FindOrder'),
        ]);

        self::assertSame([
            ['App\Ordering\PlaceOrder', 'App\Billing\Api\Charge', DependencyStatus::Allowed, null],
            ['App\Ordering\Legacy', 'App\Billing\Internal\Gateway', DependencyStatus::Violation, 'layer "Ordering" cannot use layer "Internal"'],
            ['App\Billing\Refund', 'App\Ordering\Api\FindOrder', DependencyStatus::Ignored, 'layer "Billing" cannot use layer "Ordering"'],
        ], array_map(static fn ($d): array => [$d->source, $d->target, $d->status, $d->reason], $result->dependencies));

        self::assertSame(['"App\Ordering\Legacy" cannot depend on "App\Billing\Internal\Gateway": layer "Ordering" cannot use layer "Internal".'], $result->getViolationMessages());
        self::assertSame(ViolationType::Dependency, $result->violations[0]->type);
    }

    public function testLayerImplicitlyAllowsItselfAcrossFeatures(): void
    {
        $config = new Architecture();
        $config->layer('Domain')->preventCircularDependencies();

        $architecture = ArchitectureDefinition::fromArray($config->toArray());
        $source = 'App\Store\Product\Domain\Product';
        $target = 'App\Shared\Core\Domain\Money';

        self::assertSame($architecture->layers['Domain'], $architecture->layerOf($source));
        self::assertSame($architecture->layers['Domain'], $architecture->layerOf($target));

        $result = (new ArchitectureAnalyzer())->analyze($architecture, [new ServiceDependency($source, $target)]);

        self::assertSame([], $result->violations);
        self::assertSame([], $result->dependencies);
    }

    public function testModuleRestrictionsApplyToTheSourceLayer(): void
    {
        $config = new Architecture();
        $config->layer('Domain')->isolated()->canUse('App\Shared\Core\Domain')
            ->layer('Application')->isolated()->canUse('Domain')
            ->layer('Infrastructure')->canUse('Application', 'Domain');

        $domain = 'App\Store\Product\Domain\Model\Product';
        $app = 'App\Store\Product\Application\Publish';
        $infra = 'App\Store\Product\Infrastructure\Handler';
        $money = 'App\Shared\Core\Domain\Money';
        $worker = 'App\Shared\Core\Infrastructure\Worker\Job';
        $result = (new ArchitectureAnalyzer())->analyze(ArchitectureDefinition::fromArray($config->toArray()), [
            new ServiceDependency($domain, 'App\Store\Product\Domain\Price'),
            new ServiceDependency($domain, $money),
            new ServiceDependency($domain, 'App\Store\Category\Domain\Category'),
            new ServiceDependency($domain, 'Vendor\Shared\Core\Domain\Money'),
            new ServiceDependency($domain, $worker),
            new ServiceDependency($app, $domain),
            new ServiceDependency($app, $money),
            new ServiceDependency($infra, 'App\Billing\Domain\Invoice'),
            new ServiceDependency($infra, 'App\Billing\Application\Charge'),
            new ServiceDependency($infra, $worker),
        ]);

        self::assertSame([
            'App\Store\Category\Domain\Category',
            'Vendor\Shared\Core\Domain\Money',
            $worker,
            $money,
        ], array_map(static fn ($v) => $v->target, $result->violations));
        self::assertStringContainsString('layer "Domain" cannot use layer "Infrastructure"', $result->violations[2]->message);
    }

    public function testQualifiedPermissionsOnlyGrantTheNamedLayerRoot(): void
    {
        $config = new Architecture();
        $config->layer('Domain')
            ->layer('Application')->isolated()->canUse(['Domain', 'App\Shared\Core\Domain', 'App\Shared\Identity\Domain'])
            ->layer('Presentation')->canUse('App\Shared\Core\Domain');

        $application = 'App\Store\Product\Application\Publish';
        $presentation = 'App\Store\Product\Presentation\Controller';
        $money = 'App\Shared\Core\Domain\Model\Money';
        $other = 'App\Billing\Domain\Invoice';
        $result = (new ArchitectureAnalyzer())->analyze(ArchitectureDefinition::fromArray($config->toArray()), [
            new ServiceDependency($application, 'App\Store\Product\Domain\Product'),
            new ServiceDependency($application, $money),
            new ServiceDependency($application, 'App\Shared\Identity\Domain\User'),
            new ServiceDependency($application, $other),
            new ServiceDependency($application, 'Domain\Price'),
            new ServiceDependency($application, 'App\Shared\Core\Sub\Domain\Price'),
            new ServiceDependency($presentation, $money),
            new ServiceDependency($presentation, $other),
        ]);

        self::assertSame([$other, 'Domain\Price', 'App\Shared\Core\Sub\Domain\Price', $other], array_column($result->violations, 'target'));
    }

    public function testSharedCoreLayers(): void
    {
        $config = new Architecture();
        $config->layer('Domain')
            ->layer('Application')->canUse('Domain')
            ->layer('Infrastructure')->canUse('Application', 'Domain')
            ->layer('Presentation')->canUse('Application')
            ->preventCircularDependencies()
            ->preventUncoveredServices('App\Shared\Core', 'App\Store', 'App\Billing');

        $worker = 'App\Shared\Core\Infrastructure\Worker\Job';
        $money = 'App\Shared\Core\Domain\Money';
        $result = (new ArchitectureAnalyzer())->analyze(ArchitectureDefinition::fromArray($config->toArray()), [
            new ServiceDependency('App\Store\Product\Infrastructure\Queue\Handler', $worker),
            new ServiceDependency('App\Store\Product\Application\Publish', $worker),
            new ServiceDependency('App\Store\Product\Domain\Product', $worker),
            new ServiceDependency('App\Store\Product\Application\Publish', $money),
            new ServiceDependency('App\Billing\Presentation\Controller', $money),
        ]);

        self::assertSame([
            '"App\Store\Product\Application\Publish" cannot depend on "App\Shared\Core\Infrastructure\Worker\Job": layer "Application" cannot use layer "Infrastructure".',
            '"App\Store\Product\Domain\Product" cannot depend on "App\Shared\Core\Infrastructure\Worker\Job": layer "Domain" cannot use layer "Infrastructure".',
            '"App\Billing\Presentation\Controller" cannot depend on "App\Shared\Core\Domain\Money": layer "Presentation" cannot use layer "Domain".',
        ], $result->getViolationMessages());
    }

    public function testCycleAndStaleBaselineEntry(): void
    {
        $architecture = $this->architecture(billingAccess: ['Ordering'], ignored: [['App\A', 'App\B']]);

        $result = (new ArchitectureAnalyzer())->analyze($architecture, [
            new ServiceDependency('App\Ordering\PlaceOrder', 'App\Billing\Api\Charge'),
            new ServiceDependency('App\Billing\Refund', 'App\Ordering\Api\FindOrder'),
        ]);

        self::assertSame([ViolationType::Cycle, ViolationType::StaleIgnore], array_map(static fn ($v) => $v->type, $result->violations));
        self::assertSame([
            'Circular dependency between layers: Billing -> Ordering -> Billing.',
            'The ignored dependency of "App\A" on "App\B" is not a violation. Remove it from the baseline.',
        ], $result->getViolationMessages());
    }

    public function testUncoveredServices(): void
    {
        $architecture = new ArchitectureDefinition([new LayerDefinition('Ordering', 'App\Ordering')], coveredNamespaces: ['App']);

        $result = (new ArchitectureAnalyzer())->analyze($architecture, [], [
            'App\Ordering\PlaceOrder',
            'App\Shared\Clock',
            'App\Shared\Clock',
            'App\Legacy\Mailer',
            'Psr\Log\NullLogger',
        ]);

        self::assertSame([ViolationType::Uncovered, ViolationType::Uncovered], array_map(static fn ($v) => $v->type, $result->violations));
        self::assertSame([
            '"App\Shared\Clock" is in no layer. Add its namespace to a layer.',
            '"App\Legacy\Mailer" is in no layer. Add its namespace to a layer.',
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
            public function check(ArchitectureDefinition $architecture, LayerDefinition $from, LayerDefinition $to, ServiceDependency $dependency): ?string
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
     * @param list<string>                $billingAccess
     * @param list<array{string, string}> $ignored
     */
    private function architecture(array $billingAccess = [], array $ignored = []): ArchitectureDefinition
    {
        return new ArchitectureDefinition([
            new LayerDefinition('Ordering', 'App\Ordering', ['Billing']),
            new LayerDefinition('Billing', 'App\Billing', $billingAccess),
            new LayerDefinition('Internal', 'App\Billing\Internal'),
        ], true, $ignored);
    }
}
