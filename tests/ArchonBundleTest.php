<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests;

use OpenSolid\ArchonBundle\Exception\ArchitectureViolationException;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\ChargePayment;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\PaymentGateway;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrder;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application\PlaceOrderWithInternal;
use OpenSolid\ArchonBundle\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class ArchonBundleTest extends TestCase
{
    private string $varDir;

    protected function setUp(): void
    {
        $this->varDir = sys_get_temp_dir().'/archon-bundle-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->varDir);
    }

    public function testKernelBootsWithValidArchitecture(): void
    {
        $kernel = new TestKernel($this->varDir, [PaymentGateway::class, ChargePayment::class, PlaceOrder::class]);
        $kernel->boot();

        self::assertInstanceOf(PlaceOrder::class, $kernel->getContainer()->get(PlaceOrder::class));
    }

    public function testKernelDoesNotBootWithViolation(): void
    {
        $kernel = new TestKernel($this->varDir, [PaymentGateway::class, PlaceOrderWithInternal::class]);

        $this->expectException(ArchitectureViolationException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" cannot depend on "%s": layer "Application" cannot use layer "Internal".', PlaceOrderWithInternal::class, PaymentGateway::class));

        $kernel->boot();
    }

    public function testReportModeBootsWithViolationAndCommandShowsIt(): void
    {
        $kernel = new TestKernel($this->varDir, [PaymentGateway::class, PlaceOrderWithInternal::class], 'report');
        $kernel->boot();

        $command = (new Application($kernel))->find('debug:architecture');
        $tester = new CommandTester($command);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Violations (1)', $tester->getDisplay());

        self::assertSame(0, $tester->execute(['--baseline' => true]));
        self::assertSame(\sprintf("->ignore(\\%s::class, \\%s::class)\n", PlaceOrderWithInternal::class, PaymentGateway::class), $tester->getDisplay(true));
    }
}
