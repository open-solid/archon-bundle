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
#[AsCommand(name: 'debug:architecture', description: 'Show the layers, their dependencies and the architecture violations')]
final readonly class DebugArchitectureCommand
{
    public function __construct(
        private ArchitectureReport $report,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The name of a layer, to show its dependencies')]
        ?string $layer = null,
        #[Option(description: 'Print the "->ignore()" calls that accept the current violations')]
        bool $baseline = false,
    ): int {
        if (!$this->report->layers) {
            $io->warning('No architecture is declared. Create the "config/archon.php" file.');

            return 0;
        }

        if ($baseline) {
            return $this->showBaseline($io);
        }

        if (null !== $layer) {
            return $this->showLayer($io, $layer);
        }

        $io->title('Architecture');
        $io->definitionList(
            ['Mode' => $this->report->mode->value],
            ['Circular dependencies' => $this->report->preventCircularDependencies ? 'not permitted' : 'permitted'],
            ['Services in no layer' => $this->report->coveredNamespaces ? 'not permitted in '.implode(', ', $this->report->coveredNamespaces) : 'permitted'],
        );

        $rows = [];
        foreach ($this->report->layers as $name => $config) {
            $rows[] = [
                $name,
                $config['namespace'] ?? '*\\'.$name,
                $this->list($config['can_use']),
                $this->list($this->report->getLayerDependencies($name)),
                $config['isolated'] ? 'yes' : 'no',
            ];
        }
        $io->table(['Layer', 'Namespace', 'Can use', 'Depends on', 'Isolated'], $rows);

        $this->showViolations($io);

        return 0;
    }

    private function showLayer(SymfonyStyle $io, string $layer): int
    {
        $config = $this->report->layers[$layer] ?? null;

        if (null === $config) {
            $io->error(\sprintf('Layer "%s" is not declared. The declared layers are: %s.', $layer, implode(', ', array_keys($this->report->layers))));

            return 1;
        }

        $io->title(\sprintf('Layer "%s"', $layer));
        $io->definitionList(
            ['Namespace' => $config['namespace'] ?? '*\\'.$layer],
            ['Can use' => $this->list($config['can_use'])],
            ['Isolated' => $config['isolated'] ? 'yes' : 'no'],
        );

        $io->section('Outgoing dependencies');
        $this->showDependencies($io, $this->report->getDependenciesFrom($layer), 'to');

        $io->section('Incoming dependencies');
        $this->showDependencies($io, $this->report->getDependenciesTo($layer), 'from');

        return 0;
    }

    /**
     * @param list<DependencyData> $dependencies
     * @param 'from'|'to'          $layerKey
     */
    private function showDependencies(SymfonyStyle $io, array $dependencies, string $layerKey): void
    {
        if (!$dependencies) {
            $io->text('None.');
            $io->newLine();

            return;
        }

        $rows = [];
        foreach ($dependencies as $dependency) {
            $rows[] = [$dependency[$layerKey], $dependency['source'], $dependency['target'], $dependency['status']];
        }
        $io->table(['Layer', 'Service', 'Depends on', 'Status'], $rows);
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
     * @param list<string> $items
     */
    private function list(array $items): string
    {
        return $items ? implode(', ', $items) : '-';
    }
}
