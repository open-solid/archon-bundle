<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\DependencyInjection\Compiler;

use OpenSolid\ArchonBundle\Architecture;
use OpenSolid\ArchonBundle\DependencyInjection\Compiler\ArchitecturePass;
use OpenSolid\ArchonBundle\Exception\ArchitectureViolationException;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\ChargePayment;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\PaymentGatewayInterface;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\PaymentGateway;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\RefundOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Api\FindOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithContract;
use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application\PlaceOrderWithInternal;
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

        self::assertInstanceOf(PaymentGateway::class, $container->get(PlaceOrderWithContract::class)->gateway);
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

    public function testServicesOutsideModulesAreIgnored(): void
    {
        $architecture = new Architecture();
        $architecture->module('Billing')->namespace(self::NS.'\Billing');

        $container = $this->compile($architecture, PaymentGateway::class, ChargePayment::class, PlaceOrderWithInternal::class);

        self::assertInstanceOf(PlaceOrderWithInternal::class, $container->get(PlaceOrderWithInternal::class));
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
    private function doCompile(ContainerBuilder $container, Architecture $architecture, array $services): ContainerBuilder
    {
        foreach ($services as $class) {
            $container->autowire($class)->setPublic(true);
        }

        $container->addCompilerPass(new ArchitecturePass($architecture), PassConfig::TYPE_BEFORE_REMOVING);
        $container->compile();

        return $container;
    }
}
