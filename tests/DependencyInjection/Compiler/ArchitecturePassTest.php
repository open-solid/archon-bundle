<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\DependencyInjection\Compiler;

use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\DependencyInjection\Compiler\ArchitecturePass;
use OpenSolid\ArchonBundle\Exception\ArchitectureViolationException;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\ViolationType;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\ChargePayment;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\PaymentGateway;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\RefundOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ledger\Api\Journal;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Api\FindOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithClosure;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithContract;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithInternal;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithLazyContract;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithLedger;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithNamedService;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithPayments;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithSetters;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Payments\Api\CardCharger;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Shared\Clock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class ArchitecturePassTest extends TestCase
{
    private const NS = 'OpenSolid\ArchonBundle\Tests\Fixtures\Shop';

    public function testSameLayerModuleViolationsInReport(): void
    {
        $source = 'App\Store\Product\Domain\Product';
        $target = 'App\Billing\Domain\Invoice';
        $legacy = 'App\Legacy\Domain\Price';
        $architecture = new Architecture();
        $architecture->layer('Domain')->isolated()->canUse('App\Shared\Core\Domain')
            ->preventCircularDependencies()
            ->ignore($source, $legacy);

        $container = new ContainerBuilder();
        $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);
        $container->register('invoice', $target);
        $container->register('price', $legacy);
        $container->register('money', 'App\Shared\Core\Domain\Money');
        $container->register('product', $source)->setPublic(true)
            ->addArgument(new Reference('invoice'))
            ->addArgument(new Reference('price'))
            ->addArgument(new Reference('money'));

        $this->doCompile($container, $architecture, [], Mode::Report);
        $report = $container->get(ArchitecturePass::REPORT_SERVICE);
        self::assertInstanceOf(ArchitectureReport::class, $report);
        self::assertSame([$target], array_column($report->violations, 'target'));
        self::assertStringContainsString('App\Billing', $report->violations[0]['message']);
        self::assertSame([$legacy], array_column($report->getIgnoredDependencies(), 'target'));
        self::assertSame([], $report->getLayerDependencies('Domain'));
        self::assertSame([$target, $legacy], array_column($report->getDependenciesFrom('Domain'), 'target'));
    }

    public function testAllowedLayerDependency(): void
    {
        $container = $this->compile($this->architecture(), PaymentGateway::class, ChargePayment::class, PlaceOrder::class);

        self::assertInstanceOf(PlaceOrder::class, $container->get(PlaceOrder::class));
    }

    public function testDependencyOnInternalServiceIsAViolation(): void
    {
        $violations = $this->violations($this->architecture(), PaymentGateway::class, PlaceOrderWithInternal::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithInternal::class, PaymentGateway::class),
        ], $violations);
    }

    public function testForbiddenLayerDependency(): void
    {
        $violations = $this->violations($this->architecture(), FindOrder::class, RefundOrder::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Internal" cannot use layer "Api".', RefundOrder::class, FindOrder::class),
        ], $violations);
    }

    public function testNoAccessByDefault(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Application')->layer('Api');

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Api".', PlaceOrder::class, ChargePayment::class),
        ], $this->violations($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrder::class));
    }

    public function testDependencyOnAliasOfInterfaceIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        // The interface is in the Api layer, and its implementation is in the Internal layer.
        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithContract::class]);

        self::assertInstanceOf(PlaceOrderWithContract::class, $container->get(PlaceOrderWithContract::class));
    }

    public function testDependencyOnAliasOfNamedAutowiringIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class.' $gateway', PaymentGateway::class);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithContract::class]);

        self::assertInstanceOf(PlaceOrderWithContract::class, $container->get(PlaceOrderWithContract::class));
    }

    public function testAliasDoesNotBypassLayerRule(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
        $architecture = new Architecture();
        $architecture->layer('Application')->canUse('Internal')->layer('Api')->layer('Internal');

        try {
            $this->doCompile($container, $architecture, [PaymentGateway::class, PlaceOrderWithContract::class]);
            self::fail('The container compiled, but an architecture violation was expected.');
        } catch (ArchitectureViolationException $e) {
            self::assertSame([
                \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Api".', PlaceOrderWithContract::class, PaymentGatewayInterface::class),
            ], $e->getViolations());
        }
    }

    public function testDependencyOnTheClassBehindAnAliasIsAViolation(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        try {
            $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithContract::class, PlaceOrderWithInternal::class]);
            self::fail('The container compiled, but an architecture violation was expected.');
        } catch (ArchitectureViolationException $e) {
            self::assertSame([
                \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithInternal::class, PaymentGateway::class),
            ], $e->getViolations());
        }
    }

    public function testDependencyOnAliasThatIsNotATypeIsADependencyOnTheService(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias('billing.gateway.default', PaymentGateway::class);
        $container->register(PlaceOrderWithSetters::class)->setPublic(true)
            ->addMethodCall('setAny', [new Reference('billing.gateway.default')]);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithSetters::class, PaymentGateway::class),
        ], $this->violationsOf($container, PaymentGateway::class));
    }

    public function testInterfaceThatIsAServiceIdIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->register(PaymentGatewayInterface::class, PaymentGateway::class);

        $this->doCompile($container, $this->architecture(), [PlaceOrderWithContract::class]);

        self::assertInstanceOf(PlaceOrderWithContract::class, $container->get(PlaceOrderWithContract::class));
    }

    public function testDecoratorOfAnInterfaceAliasIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
        $container->register('billing.gateway.decorator', PaymentGateway::class)
            ->setDecoratedService(PaymentGatewayInterface::class);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithContract::class]);

        self::assertInstanceOf(PlaceOrderWithContract::class, $container->get(PlaceOrderWithContract::class));
    }

    public function testImplementationWithoutAliasIsADependencyOnTheDeclaredInterface(): void
    {
        $container = new ContainerBuilder();
        $container->register('billing.gateway.memory', PaymentGateway::class);
        $container->register(PlaceOrderWithContract::class)->setPublic(true)
            ->addArgument(new Reference('billing.gateway.memory'));

        $this->doCompile($container, $this->architecture(), []);

        self::assertInstanceOf(PlaceOrderWithContract::class, $container->get(PlaceOrderWithContract::class));
    }

    public function testLazyArgumentIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithLazyContract::class]);
        $report = $container->get(ArchitecturePass::REPORT_SERVICE);

        self::assertInstanceOf(ArchitectureReport::class, $report);
        self::assertSame([], $report->violations);
        self::assertSame([PaymentGatewayInterface::class], array_column($report->getDependenciesFrom('Application'), 'target'));
        // The lazy proxy of Symfony is not a service of the Api layer.
        self::assertSame([], $report->getDependenciesFrom('Api'));
    }

    public function testServiceClosureIsADependencyOnTheInterfaceOfTheAttribute(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithClosure::class]);

        self::assertInstanceOf(PlaceOrderWithClosure::class, $container->get(PlaceOrderWithClosure::class));
    }

    public function testStaticFactoryParameterIsADependencyOnTheInterface(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);
        $container->register(PlaceOrderWithSetters::class)->setPublic(true)
            ->setFactory([null, 'create'])
            ->addArgument(new Reference(PaymentGatewayInterface::class));

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class]);

        self::assertInstanceOf(PlaceOrderWithSetters::class, $container->get(PlaceOrderWithSetters::class));
    }

    public function testAttributeThatNamesTheClassIsADependencyOnTheClass(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithNamedService::class, PaymentGateway::class),
        ], $this->violationsOf($container, PaymentGateway::class, PlaceOrderWithNamedService::class));
    }

    public function testAllViolationsAreReported(): void
    {
        $violations = $this->violations(
            $this->architecture(),
            PaymentGateway::class,
            ChargePayment::class,
            FindOrder::class,
            PlaceOrder::class,
            PlaceOrderWithInternal::class,
            RefundOrder::class,
        );

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithInternal::class, PaymentGateway::class),
            \sprintf('"%s" cannot depend on "%s": layer "Internal" cannot use layer "Api".', RefundOrder::class, FindOrder::class),
            'Circular dependency between layers: Api -> Internal -> Api.',
        ], $violations);
    }

    public function testCircularDependencyIsAViolation(): void
    {
        $architecture = $this->mutualArchitecture()->preventCircularDependencies();

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, RefundOrder::class);

        self::assertSame(['Circular dependency between layers: Api -> Internal -> Api.'], $violations);
    }

    public function testCircularDependencyIsValidByDefault(): void
    {
        $container = $this->compile($this->mutualArchitecture(), PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, RefundOrder::class);

        self::assertInstanceOf(RefundOrder::class, $container->get(RefundOrder::class));
    }

    public function testAccessIsNotTransitive(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Application')->canUse('Payments')
            ->layer('Payments')->canUse('Ledger')
            ->layer('Ledger');

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Ledger".', PlaceOrderWithLedger::class, Journal::class),
        ], $this->violations($architecture, CardCharger::class, Journal::class, PlaceOrderWithPayments::class, PlaceOrderWithLedger::class));
    }

    public function testIgnoredDependencyIsNotAViolation(): void
    {
        $architecture = $this->architecture()->ignore(PlaceOrderWithInternal::class, PaymentGateway::class);

        $container = $this->compile($architecture, PaymentGateway::class, PlaceOrderWithInternal::class);

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));
    }

    public function testIgnoredDependencyThatIsNotAViolationIsAnError(): void
    {
        $architecture = $this->architecture()
            ->ignore(PlaceOrder::class, ChargePayment::class)
            ->ignore(PlaceOrderWithInternal::class, PaymentGateway::class);

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrder::class);

        self::assertSame([
            \sprintf('The ignored dependency of "%s" on "%s" is not a violation. Remove it from the baseline.', PlaceOrder::class, ChargePayment::class),
            \sprintf('The ignored dependency of "%s" on "%s" is not a violation. Remove it from the baseline.', PlaceOrderWithInternal::class, PaymentGateway::class),
        ], $violations);
    }

    public function testIgnoredDependencyIsNotPartOfACycle(): void
    {
        $architecture = $this->architecture()->ignore(RefundOrder::class, FindOrder::class);

        $container = $this->compile($architecture, PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, RefundOrder::class);

        self::assertInstanceOf(RefundOrder::class, $container->get(RefundOrder::class));
    }

    public function testReportModeCompilesAndRecordsTheViolations(): void
    {
        $container = new ContainerBuilder();
        $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);
        $architecture = $this->architecture()->ignore(RefundOrder::class, FindOrder::class);

        $this->doCompile($container, $architecture, [PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, PlaceOrderWithInternal::class, RefundOrder::class], Mode::Report);

        $report = $container->get(ArchitecturePass::REPORT_SERVICE);

        self::assertInstanceOf(ArchitectureReport::class, $report);
        self::assertSame(Mode::Report, $report->mode);
        self::assertTrue($report->preventCircularDependencies);
        self::assertSame(['Application', 'Api', 'Internal'], array_keys($report->layers));
        self::assertSame(['Api', 'Internal'], $report->getLayerDependencies('Application'));
        self::assertSame(['Internal'], $report->getLayerDependencies('Api'));
        self::assertSame([
            [
                'type' => ViolationType::Dependency->value,
                'message' => \sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithInternal::class, PaymentGateway::class),
                'source' => PlaceOrderWithInternal::class,
                'target' => PaymentGateway::class,
            ],
        ], $report->violations);
        self::assertSame([
            ['from' => 'Internal', 'to' => 'Api', 'source' => RefundOrder::class, 'target' => FindOrder::class, 'status' => DependencyStatus::Ignored->value],
        ], $report->getIgnoredDependencies());
        self::assertCount(2, $report->getDependenciesFrom('Application'));
        self::assertCount(2, $report->getDependenciesTo('Internal'));
        self::assertStringContainsString('Architecture violation: ', implode("\n", array_filter($container->getCompiler()->getLog(), \is_string(...))));
    }

    public function testReportAcceptsAPercentSign(): void
    {
        $container = new ContainerBuilder();
        $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);
        $architecture = new Architecture();
        $architecture
            ->layer('50% Ordering')->namespace(self::NS.'\Ordering')
            ->layer('100% Billing')->namespace(self::NS.'\Billing');

        $this->doCompile($container, $architecture, [PaymentGateway::class, PlaceOrderWithInternal::class], Mode::Report);

        $report = $container->get(ArchitecturePass::REPORT_SERVICE);

        self::assertInstanceOf(ArchitectureReport::class, $report);
        self::assertSame(['50% Ordering', '100% Billing'], array_keys($report->layers));
        self::assertSame(['100% Billing'], $report->getLayerDependencies('50% Ordering'));
        self::assertSame(\sprintf('"%s" cannot depend on "%s": layer "50%% Ordering" cannot use layer "100%% Billing".', PlaceOrderWithInternal::class, PaymentGateway::class), $report->violations[0]['message']);
    }

    public function testReportArgumentsAreTwoStringsForAllDependenciesAndViolations(): void
    {
        $container = new ContainerBuilder();
        $definition = $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, ChargePayment::class, PlaceOrder::class, PlaceOrderWithInternal::class], Mode::Report);

        self::assertIsString($definition->getArgument(3));
        self::assertIsString($definition->getArgument(4));
    }

    public function testEnforceModeIsTheDefault(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(ArchitecturePass::MODE_PARAMETER, Mode::Report->value);

        // The mode of the container parameter applies when the pass has no mode.
        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithInternal::class], null);

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));

        $this->expectException(ArchitectureViolationException::class);

        $this->doCompile(new ContainerBuilder(), $this->architecture(), [PaymentGateway::class, PlaceOrderWithInternal::class], null);
    }

    public function testServicesOutsideLayersAreIgnored(): void
    {
        $architecture = new Architecture();
        $architecture->layer('Billing')->namespace(self::NS.'\Billing');

        $container = $this->compile($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrderWithInternal::class);

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));
    }

    public function testUncoveredServiceIsAViolation(): void
    {
        $architecture = $this->architecture()->preventUncoveredServices(self::NS);

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrder::class, Clock::class);

        self::assertSame([
            \sprintf('"%s" is in no layer. Add its namespace to a layer.', Clock::class),
        ], $violations);
    }

    public function testUncoveredCheckDoesNotIncludeOtherNamespacesAndSpecialServices(): void
    {
        $architecture = $this->architecture()->preventUncoveredServices(self::NS.'\\Billing', 'Symfony');
        $container = new ContainerBuilder();
        $container->register('abstract_clock', Clock::class)->setAbstract(true);
        $container->register('synthetic_clock', Clock::class)->setSynthetic(true);

        $this->doCompile($container, $architecture, [PaymentGateway::class, ChargePayment::class]);

        self::assertInstanceOf(ChargePayment::class, $container->get(ChargePayment::class));
    }

    public function testNoArchitectureIsValid(): void
    {
        $container = new ContainerBuilder();
        $container->autowire(PaymentGateway::class)->setPublic(true);
        $container->autowire(PlaceOrderWithInternal::class)->setPublic(true);
        $container->addCompilerPass(new ArchitecturePass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->compile();

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));
    }

    private function architecture(): Architecture
    {
        $architecture = new Architecture();

        return $architecture
            ->layer('Application')->canUse('Api')
            ->layer('Api')->canUse('Internal')
            ->layer('Internal')
            ->preventCircularDependencies()
        ;
    }

    private function mutualArchitecture(): Architecture
    {
        return (new Architecture())
            ->layer('Api')->canUse('Internal')
            ->layer('Internal')->canUse('Api')
            ->preventCircularDependencies(false)
        ;
    }

    /**
     * @param class-string ...$services
     */
    private function compile(Architecture $architecture, string ...$services): ContainerBuilder
    {
        return $this->doCompile(new ContainerBuilder(), $architecture, array_values($services));
    }

    /**
     * @param class-string ...$services
     *
     * @return list<string>
     */
    private function violations(Architecture $architecture, string ...$services): array
    {
        try {
            $this->doCompile(new ContainerBuilder(), $architecture, array_values($services));
        } catch (ArchitectureViolationException $e) {
            self::assertStringContainsString(\sprintf('Architecture violations found (%d):', \count($e->getViolations())), $e->getMessage());

            return $e->getViolations();
        }

        self::fail('The container compiled, but an architecture violation was expected.');
    }

    /**
     * @param class-string ...$services
     *
     * @return list<string>
     */
    private function violationsOf(ContainerBuilder $container, string ...$services): array
    {
        try {
            $this->doCompile($container, $this->architecture(), array_values($services));
        } catch (ArchitectureViolationException $e) {
            return $e->getViolations();
        }

        self::fail('The container compiled, but an architecture violation was expected.');
    }

    /**
     * @param list<class-string> $services
     */
    private function doCompile(ContainerBuilder $container, Architecture $architecture, array $services, ?Mode $mode = Mode::Enforce): ContainerBuilder
    {
        foreach ($services as $class) {
            $container->autowire($class)->setPublic(true);
        }

        $container->addCompilerPass(new ArchitecturePass($architecture, $mode), PassConfig::TYPE_BEFORE_REMOVING);
        $container->compile();

        return $container;
    }
}
