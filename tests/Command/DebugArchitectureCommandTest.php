<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Command;

use OpenSolid\ArchonBundle\Command\DebugArchitectureCommand;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\ViolationType;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class DebugArchitectureCommandTest extends TestCase
{
    public function testNoArchitecture(): void
    {
        $tester = $this->tester(new ArchitectureReport());

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('No architecture is declared.', $tester->getDisplay());
    }

    public function testOverview(): void
    {
        $tester = $this->tester($this->report());

        self::assertSame(0, $tester->execute([]));

        $display = $tester->getDisplay();

        self::assertStringContainsString('report', $display);
        self::assertStringContainsString('not permitted', $display);
        self::assertMatchesRegularExpression('/Services in no module\s+not permitted in App/', $display);
        self::assertMatchesRegularExpression('/Ordering\s+App\\\\Ordering\s+Billing, Shipping \(transitive\)\s+Api\s+Billing/', $display);
        self::assertMatchesRegularExpression('/Billing\s+App\\\\Billing\s+-\s+Api\s+Ordering/', $display);
        self::assertStringContainsString('The baseline accepts 1 dependency.', $display);
        self::assertStringContainsString('Violations (2)', $display);
        self::assertStringContainsString('module "Billing" does not export it.', $display);
    }

    public function testOverviewWithoutViolations(): void
    {
        $tester = $this->tester(new ArchitectureReport(modules: ['Billing' => ['namespace' => 'App\Billing', 'imports' => [], 'exports' => []]]));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('No violations.', $tester->getDisplay());
        self::assertStringContainsString('enforce', $tester->getDisplay());
        self::assertMatchesRegularExpression('/Services in no module\s+permitted/', $tester->getDisplay());
    }

    public function testModule(): void
    {
        $tester = $this->tester($this->report());

        self::assertSame(0, $tester->execute(['module' => 'Ordering']));

        $display = $tester->getDisplay();

        self::assertStringContainsString('Module "Ordering"', $display);
        self::assertMatchesRegularExpression('/Billing\s+App\\\\Ordering\\\\PlaceOrder\s+App\\\\Billing\\\\Api\\\\ChargePayment\s+allowed/', $display);
        self::assertMatchesRegularExpression('/Billing\s+App\\\\Ordering\\\\Legacy\s+App\\\\Billing\\\\Internal\\\\Gateway\s+violation/', $display);
        self::assertMatchesRegularExpression('/Billing\s+App\\\\Billing\\\\Internal\\\\Refund\s+App\\\\Ordering\\\\Api\\\\FindOrder\s+ignored/', $display);
    }

    public function testUnknownModule(): void
    {
        $tester = $this->tester($this->report());

        self::assertSame(1, $tester->execute(['module' => 'Shipping']));
        self::assertStringContainsString('Module "Shipping" is not declared.', $tester->getDisplay());
    }

    public function testBaseline(): void
    {
        $tester = $this->tester($this->report());

        self::assertSame(0, $tester->execute(['--baseline' => true]));
        self::assertSame(<<<'TXT'
            ->ignore(\App\Billing\Internal\Refund::class, \App\Ordering\Api\FindOrder::class)
            ->ignore(\App\Ordering\Legacy::class, \App\Billing\Internal\Gateway::class)

            TXT, $tester->getDisplay(true));
    }

    private function tester(ArchitectureReport $report): CommandTester
    {
        $command = (new Application())->addCommand(new DebugArchitectureCommand($report));

        self::assertNotNull($command);

        return new CommandTester($command);
    }

    private function report(): ArchitectureReport
    {
        return new ArchitectureReport(
            Mode::Report->value,
            true,
            [
                'Ordering' => ['namespace' => 'App\Ordering', 'imports' => ['Billing' => false, 'Shipping' => true], 'exports' => ['Api']],
                'Billing' => ['namespace' => 'App\Billing', 'imports' => [], 'exports' => ['Api']],
            ],
            [
                ['from' => 'Ordering', 'to' => 'Billing', 'source' => 'App\Ordering\PlaceOrder', 'target' => 'App\Billing\Api\ChargePayment', 'status' => DependencyStatus::Allowed->value],
                ['from' => 'Ordering', 'to' => 'Billing', 'source' => 'App\Ordering\Legacy', 'target' => 'App\Billing\Internal\Gateway', 'status' => DependencyStatus::Violation->value],
                ['from' => 'Billing', 'to' => 'Ordering', 'source' => 'App\Billing\Internal\Refund', 'target' => 'App\Ordering\Api\FindOrder', 'status' => DependencyStatus::Ignored->value],
            ],
            [
                [
                    'type' => ViolationType::Dependency->value,
                    'message' => '"App\Ordering\Legacy" cannot depend on "App\Billing\Internal\Gateway": module "Billing" does not export it.',
                    'source' => 'App\Ordering\Legacy',
                    'target' => 'App\Billing\Internal\Gateway',
                ],
                [
                    'type' => ViolationType::Cycle->value,
                    'message' => 'Circular dependency between modules: Billing -> Ordering -> Billing.',
                    'source' => null,
                    'target' => null,
                ],
            ],
            ['App'],
        );
    }
}
