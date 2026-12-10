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
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\ChargePayment;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\PaymentGatewayInterface;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\PaymentGateway;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\RefundOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ledger\Api\Journal;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Api\FindOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithContract;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithInternal;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithLedger;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithPayments;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Payments\Api\CardCharger;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Shared\Clock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ArchitecturePassTest extends TestCase
{
    private const NS = 'OpenSolid\ArchonBundle\Tests\Fixtures\Module';

    public function testDependencyOnExportedServiceIsValid(): void
    {
        $container = $this->compile($this->architecture(), PaymentGateway::class, ChargePayment::class, PlaceOrder::class);

        self::assertInstanceOf(PlaceOrder::class, $container->get(PlaceOrder::class));
    }

    public function testDependencyOnInternalServiceIsAViolation(): void
    {
        $violations = $this->violations($this->architecture(), PaymentGateway::class, PlaceOrderWithInternal::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Billing" does not export it.', PlaceOrderWithInternal::class, PaymentGateway::class),
        ], $violations);
    }

    public function testDependencyOnModuleThatIsNotImportedIsAViolation(): void
    {
        $violations = $this->violations($this->architecture(), FindOrder::class, RefundOrder::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Billing" does not import module "Ordering".', RefundOrder::class, FindOrder::class),
        ], $violations);
    }

    public function testModuleIsInternalByDefault(): void
    {
        $architecture = new Architecture();
        $architecture
            ->module('Ordering')->namespace(self::NS.'\Ordering')->imports('Billing')
            ->module('Billing')->namespace(self::NS.'\Billing');

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrder::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Billing" does not export it.', PlaceOrder::class, ChargePayment::class),
        ], $violations);
    }

    public function testInternalServiceBehindExportedAliasIsValid(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(PaymentGatewayInterface::class, PaymentGateway::class);

        $this->doCompile($container, $this->architecture(), [PaymentGateway::class, PlaceOrderWithContract::class]);

        $service = $container->get(PlaceOrderWithContract::class);

        self::assertInstanceOf(PlaceOrderWithContract::class, $service);
        self::assertInstanceOf(PaymentGateway::class, $service->gateway);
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
            \sprintf('"%s" cannot depend on "%s": module "Billing" does not export it.', PlaceOrderWithInternal::class, PaymentGateway::class),
            \sprintf('"%s" cannot depend on "%s": module "Billing" does not import module "Ordering".', RefundOrder::class, FindOrder::class),
            'Circular dependency between modules: Billing -> Ordering -> Billing.',
        ], $violations);
    }

    public function testCircularDependencyIsAViolation(): void
    {
        $architecture = $this->mutualArchitecture()->preventCircularDependencies();

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, RefundOrder::class);

        self::assertSame(['Circular dependency between modules: Billing -> Ordering -> Billing.'], $violations);
    }

    public function testCircularDependencyIsValidByDefault(): void
    {
        $container = $this->compile($this->mutualArchitecture(), PaymentGateway::class, ChargePayment::class, FindOrder::class, PlaceOrder::class, RefundOrder::class);

        self::assertInstanceOf(RefundOrder::class, $container->get(RefundOrder::class));
    }

    public function testTransitiveImportGivesAccessToTheModulesOfTheImport(): void
    {
        $container = $this->compile($this->chainArchitecture(true, true, true), CardCharger::class, Journal::class, PlaceOrderWithPayments::class, PlaceOrderWithLedger::class);

        self::assertInstanceOf(PlaceOrderWithLedger::class, $container->get(PlaceOrderWithLedger::class));
    }

    public function testImportIsNotTransitiveByDefault(): void
    {
        $violations = $this->violations($this->chainArchitecture(), CardCharger::class, Journal::class, PlaceOrderWithPayments::class, PlaceOrderWithLedger::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Ordering" does not import module "Payments".', PlaceOrderWithPayments::class, CardCharger::class),
            \sprintf('"%s" cannot depend on "%s": module "Ordering" does not import module "Ledger".', PlaceOrderWithLedger::class, Journal::class),
        ], $violations);
    }

    public function testTransitiveImportStopsAtAnImportThatIsNotTransitive(): void
    {
        $violations = $this->violations($this->chainArchitecture(true, false, true), CardCharger::class, Journal::class, PlaceOrderWithPayments::class, PlaceOrderWithLedger::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Ordering" does not import module "Ledger".', PlaceOrderWithLedger::class, Journal::class),
        ], $violations);
    }

    public function testTransitiveImportDoesNotGiveAccessToInternalServices(): void
    {
        $architecture = new Architecture();
        $architecture
            ->module('Ordering')->namespace(self::NS.'\Ordering')->imports('Billing', transitive: true)
            ->module('Billing')->namespace(self::NS.'\Billing')->imports('Payments')
            ->module('Payments')->namespace(self::NS.'\Payments');

        $violations = $this->violations($architecture, CardCharger::class, PlaceOrderWithPayments::class);

        self::assertSame([
            \sprintf('"%s" cannot depend on "%s": module "Payments" does not export it.', PlaceOrderWithPayments::class, CardCharger::class),
        ], $violations);
    }

    public function testTransitiveImportsWithACycleAreResolved(): void
    {
        $architecture = new Architecture();
        $architecture
            ->module('Ordering')->namespace(self::NS.'\Ordering')->imports('Billing', transitive: true)
            ->module('Billing')->namespace(self::NS.'\Billing')->imports(['Ordering', 'Payments'], transitive: true)
            ->module('Payments')->namespace(self::NS.'\Payments')->exports('Api');

        $container = $this->compile($architecture, CardCharger::class, PlaceOrderWithPayments::class);

        self::assertInstanceOf(PlaceOrderWithPayments::class, $container->get(PlaceOrderWithPayments::class));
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
        self::assertSame(['Ordering', 'Billing'], array_keys($report->modules));
        self::assertSame(['Billing'], $report->getModuleDependencies('Ordering'));
        self::assertSame(['Ordering'], $report->getModuleDependencies('Billing'));
        self::assertSame([
            [
                'type' => ViolationType::Dependency->value,
                'message' => \sprintf('"%s" cannot depend on "%s": module "Billing" does not export it.', PlaceOrderWithInternal::class, PaymentGateway::class),
                'source' => PlaceOrderWithInternal::class,
                'target' => PaymentGateway::class,
            ],
        ], $report->violations);
        self::assertSame([
            ['from' => 'Billing', 'to' => 'Ordering', 'source' => RefundOrder::class, 'target' => FindOrder::class, 'status' => DependencyStatus::Ignored->value],
        ], $report->getIgnoredDependencies());
        self::assertCount(2, $report->getDependenciesFrom('Ordering'));
        self::assertCount(2, $report->getDependenciesTo('Billing'));
        self::assertStringContainsString('Architecture violation: ', implode("\n", array_filter($container->getCompiler()->getLog(), \is_string(...))));
    }

    public function testReportAcceptsAPercentSign(): void
    {
        $container = new ContainerBuilder();
        $container->register(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)->setPublic(true);
        $architecture = new Architecture();
        $architecture
            ->module('50% Ordering')->namespace(self::NS.'\Ordering')->imports('100% Billing')
            ->module('100% Billing')->namespace(self::NS.'\Billing');

        $this->doCompile($container, $architecture, [PaymentGateway::class, PlaceOrderWithInternal::class], Mode::Report);

        $report = $container->get(ArchitecturePass::REPORT_SERVICE);

        self::assertInstanceOf(ArchitectureReport::class, $report);
        self::assertSame(['50% Ordering', '100% Billing'], array_keys($report->modules));
        self::assertSame(['100% Billing'], $report->getModuleDependencies('50% Ordering'));
        self::assertSame(\sprintf('"%s" cannot depend on "%s": module "100%% Billing" does not export it.', PlaceOrderWithInternal::class, PaymentGateway::class), $report->violations[0]['message']);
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

    public function testServicesOutsideModulesAreIgnored(): void
    {
        $architecture = new Architecture();
        $architecture->module('Billing')->namespace(self::NS.'\Billing');

        $container = $this->compile($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrderWithInternal::class);

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));
    }

    public function testUncoveredServiceIsAViolation(): void
    {
        $architecture = $this->architecture()->preventUncoveredServices(self::NS);

        $violations = $this->violations($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrder::class, Clock::class);

        self::assertSame([
            \sprintf('"%s" is in no module. Add its namespace to a module.', Clock::class),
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
            ->module('Ordering')
                ->namespace(self::NS.'\Ordering')
                ->imports('Billing')
                ->exports('Api')
            ->module('Billing')
                ->namespace(self::NS.'\Billing')
                ->exports('Api')
            ->preventCircularDependencies()
        ;
    }

    /**
     * Ordering imports Billing, Billing imports Payments, Payments imports Ledger.
     * Each argument is the "transitive" flag of one import.
     */
    private function chainArchitecture(?bool $ordering = null, ?bool $billing = null, ?bool $payments = null): Architecture
    {
        $architecture = new Architecture();
        $architecture
            ->module('Ordering')->namespace(self::NS.'\Ordering')->imports('Billing', ...$this->flag($ordering))
            ->module('Billing')->namespace(self::NS.'\Billing')->imports('Payments', ...$this->flag($billing))->exports('Api')
            ->module('Payments')->namespace(self::NS.'\Payments')->imports('Ledger', ...$this->flag($payments))->exports('Api')
            ->module('Ledger')->namespace(self::NS.'\Ledger')->exports('Api');

        return $architecture;
    }

    /**
     * Passes the "transitive" argument only when a test sets it, to keep the default of imports().
     *
     * @return array{}|array{transitive: bool}
     */
    private function flag(?bool $transitive): array
    {
        return null === $transitive ? [] : ['transitive' => $transitive];
    }

    private function mutualArchitecture(): Architecture
    {
        $architecture = new Architecture();

        return $architecture
            ->module('Ordering')->namespace(self::NS.'\Ordering')->imports('Billing')->exports('Api')
            ->module('Billing')->namespace(self::NS.'\Billing')->imports('Ordering')->exports('Api')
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
