<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Report;

use OpenSolid\ArchonBundle\Analysis\AnalysisResult;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\Model\Dependency;
use OpenSolid\ArchonBundle\Model\DependencyStatus;
use OpenSolid\ArchonBundle\Model\Violation;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use PHPUnit\Framework\TestCase;

final class ArchitectureReportTest extends TestCase
{
    private const CONFIG = [
        'modules' => [
            'Ordering' => ['namespace' => 'App\Ordering', 'imports' => ['Billing' => false], 'exports' => ['Api']],
            'Billing' => ['namespace' => 'App\Billing', 'imports' => [], 'exports' => ['Api']],
        ],
        'prevent_circular_dependencies' => true,
        'ignored' => [],
        'covered_namespaces' => ['App'],
    ];

    public function testArgumentsArePackedAndTheReportUnpacksThem(): void
    {
        $result = $this->analysisResult();
        $arguments = ArchitectureReport::createArguments(Mode::Report, self::CONFIG, $result);

        self::assertIsString($arguments[3], 'The container gets one value for all dependencies.');
        self::assertIsString($arguments[4], 'The container gets one value for all violations.');
        self::assertSame(1, substr_count($arguments[3], 'PlaceOrder'), 'Each class is in the packed string one time only.');

        $report = new ArchitectureReport(...$arguments);

        self::assertSame(Mode::Report, $report->mode);
        self::assertTrue($report->preventCircularDependencies);
        self::assertSame(self::CONFIG['modules'], $report->modules);
        self::assertSame(['App'], $report->coveredNamespaces);
        self::assertSame(array_map(static fn (Dependency $d): array => $d->toArray(), $result->dependencies), $report->dependencies);
        self::assertSame(array_map(static fn (Violation $v): array => $v->toArray(), $result->violations), $report->violations);
    }

    public function testQueries(): void
    {
        $report = new ArchitectureReport(...ArchitectureReport::createArguments(Mode::Report, self::CONFIG, $this->analysisResult()));

        self::assertSame(['Billing'], $report->getModuleDependencies('Ordering'));
        self::assertSame(['Ordering'], $report->getModuleDependencies('Billing'));
        self::assertSame([], $report->getModuleDependencies('Unknown'));
        self::assertSame(['App\Billing\Api\Charge', 'App\Billing\Internal\Gateway', 'App\Billing\Api\Charge'], array_column($report->getDependenciesFrom('Ordering'), 'target'));
        self::assertSame([], $report->getDependenciesFrom('Unknown'));
        self::assertSame(['App\Billing\Refund'], array_column($report->getDependenciesTo('Ordering'), 'source'));
        self::assertSame(['App\Billing\Refund'], array_column($report->getIgnoredDependencies(), 'source'));
    }

    public function testEmptyResultNeedsNoPackedString(): void
    {
        $arguments = ArchitectureReport::createArguments(Mode::Enforce, self::CONFIG, new AnalysisResult());

        self::assertSame([], $arguments[3]);
        self::assertSame([], $arguments[4]);

        $report = new ArchitectureReport(...$arguments);

        self::assertSame([], $report->dependencies);
        self::assertSame([], $report->violations);
        self::assertSame([], $report->getModuleDependencies('Ordering'));
    }

    public function testStringsThatAreNotUtf8StayInLists(): void
    {
        $dependency = new Dependency('Ordering', 'Billing', "App\\Ordering\\Caf\xE9", 'App\Billing\Internal\Gateway', DependencyStatus::Violation, 'module "Billing" does not export it');
        $result = new AnalysisResult([$dependency], [Violation::dependency($dependency)]);

        $report = new ArchitectureReport(...ArchitectureReport::createArguments(Mode::Report, self::CONFIG, $result));

        self::assertSame([$dependency->toArray()], $report->dependencies);
        self::assertSame("App\\Ordering\\Caf\xE9", $report->violations[0]['source']);
    }

    public function testListsAreAccepted(): void
    {
        $dependency = ['from' => 'Ordering', 'to' => 'Billing', 'source' => 'App\Ordering\PlaceOrder', 'target' => 'App\Billing\Api\Charge', 'status' => DependencyStatus::Allowed->value];

        $report = new ArchitectureReport(dependencies: [$dependency]);

        self::assertSame([$dependency], $report->dependencies);
        self::assertSame(['Billing'], $report->getModuleDependencies('Ordering'));
    }

    public function testPackedStringThatIsNotValidIsAnError(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        new ArchitectureReport(dependencies: '"not a packed list"');
    }

    private function analysisResult(): AnalysisResult
    {
        $violation = new Dependency('Ordering', 'Billing', 'App\Ordering\Legacy', 'App\Billing\Internal\Gateway', DependencyStatus::Violation, 'module "Billing" does not export it');

        return new AnalysisResult([
            new Dependency('Ordering', 'Billing', 'App\Ordering\PlaceOrder', 'App\Billing\Api\Charge', DependencyStatus::Allowed),
            $violation,
            new Dependency('Ordering', 'Billing', 'App\Ordering\Checkout', 'App\Billing\Api\Charge', DependencyStatus::Allowed),
            new Dependency('Billing', 'Ordering', 'App\Billing\Refund', 'App\Ordering\Api\FindOrder', DependencyStatus::Ignored, 'module "Billing" does not import module "Ordering"'),
        ], [
            Violation::dependency($violation),
            Violation::cycle(['Billing', 'Ordering', 'Billing']),
            Violation::uncovered('App\Shared\Clock'),
        ]);
    }
}
