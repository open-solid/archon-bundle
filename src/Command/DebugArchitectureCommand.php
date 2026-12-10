<?php

declare(strict_types=1);

/*
 * This file is part of OpenSolid package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenSolid\ArchonBundle\Command;

use OpenSolid\ArchonBundle\Model\ViolationType;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @phpstan-import-type DependencyData from ArchitectureReport
 */
#[AsCommand(name: 'debug:architecture', description: 'Show the modules, their dependencies and the architecture violations')]
final readonly class DebugArchitectureCommand
{
    public function __construct(
        private ArchitectureReport $report,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The name of a module, to show its dependencies')]
        ?string $module = null,
        #[Option(description: 'Print the "->ignore()" calls that accept the current violations')]
        bool $baseline = false,
    ): int {
        if (!$this->report->modules) {
            $io->warning('No architecture is declared. Create the "config/archon.php" file.');

            return 0;
        }

        if ($baseline) {
            return $this->showBaseline($io);
        }

        if (null !== $module) {
            return $this->showModule($io, $module);
        }

        $io->title('Architecture');
        $io->definitionList(
            ['Mode' => $this->report->mode->value],
            ['Circular dependencies' => $this->report->preventCircularDependencies ? 'not permitted' : 'permitted'],
            ['Services in no module' => $this->report->coveredNamespaces ? 'not permitted in '.implode(', ', $this->report->coveredNamespaces) : 'permitted'],
        );

        $rows = [];
        foreach ($this->report->modules as $name => $config) {
            $rows[] = [
                $name,
                $config['namespace'],
                $this->imports($config['imports']),
                $this->list($config['exports']),
                $this->list($this->report->getModuleDependencies($name)),
            ];
        }
        $io->table(['Module', 'Namespace', 'Imports', 'Exports', 'Depends on'], $rows);

        $this->showViolations($io);

        return 0;
    }

    private function showModule(SymfonyStyle $io, string $module): int
    {
        $config = $this->report->modules[$module] ?? null;

        if (null === $config) {
            $io->error(\sprintf('Module "%s" is not declared. The declared modules are: %s.', $module, implode(', ', array_keys($this->report->modules))));

            return 1;
        }

        $io->title(\sprintf('Module "%s"', $module));
        $io->definitionList(
            ['Namespace' => $config['namespace']],
            ['Imports' => $this->imports($config['imports'])],
            ['Exports' => $this->list($config['exports'])],
        );

        $io->section('Dependencies on other modules');
        $this->showDependencies($io, $this->report->getDependenciesFrom($module), 'to');

        $io->section('Dependencies of other modules on this module');
        $this->showDependencies($io, $this->report->getDependenciesTo($module), 'from');

        return 0;
    }

    /**
     * @param list<DependencyData> $dependencies
     * @param 'from'|'to'          $moduleKey
     */
    private function showDependencies(SymfonyStyle $io, array $dependencies, string $moduleKey): void
    {
        if (!$dependencies) {
            $io->text('None.');
            $io->newLine();

            return;
        }

        $rows = [];
        foreach ($dependencies as $dependency) {
            $rows[] = [$dependency[$moduleKey], $dependency['source'], $dependency['target'], $dependency['status']];
        }
        $io->table(['Module', 'Service', 'Depends on', 'Status'], $rows);
    }

    private function showViolations(SymfonyStyle $io): void
    {
        $ignored = \count($this->report->getIgnoredDependencies());
        if ($ignored) {
            $io->note(\sprintf('The baseline accepts %d %s.', $ignored, 1 === $ignored ? 'dependency' : 'dependencies'));
        }

        if (!$this->report->violations) {
            $io->success('No violations.');

            return;
        }

        $io->section(\sprintf('Violations (%d)', \count($this->report->violations)));
        $io->listing(array_column($this->report->violations, 'message'));
    }

    private function showBaseline(SymfonyStyle $io): int
    {
        $entries = [];
        foreach ($this->report->getIgnoredDependencies() as $dependency) {
            $entries[] = [$dependency['source'], $dependency['target']];
        }
        foreach ($this->report->violations as $violation) {
            if (ViolationType::Dependency->value === $violation['type']) {
                $entries[] = [$violation['source'], $violation['target']];
            }
        }

        if (!$entries) {
            $io->success('No violations. A baseline is not necessary.');

            return 0;
        }

        foreach ($entries as [$source, $target]) {
            $io->writeln(\sprintf('->ignore(\\%s::class, \\%s::class)', $source, $target));
        }

        return 0;
    }

    /**
     * @param array<string, bool> $imports
     */
    private function imports(array $imports): string
    {
        $items = [];
        foreach ($imports as $module => $transitive) {
            $items[] = $transitive ? $module.' (transitive)' : (string) $module;
        }

        return $this->list($items);
    }

    /**
     * @param list<string> $items
     */
    private function list(array $items): string
    {
        return $items ? implode(', ', $items) : '-';
    }
}
