<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle;

/**
 * The result of the architecture check of the compiled container.
 *
 * @phpstan-type ModuleConfig array{namespace: string, imports: list<string>, exports: list<string>}
 * @phpstan-type Dependency array{from: string, to: string, source: string, target: string, status: 'allowed'|'ignored'|'violation'}
 * @phpstan-type Violation array{type: 'dependency'|'cycle'|'stale_ignore', message: string, source: ?string, target: ?string}
 */
final readonly class ArchitectureReport
{
    public const STATUS_ALLOWED = 'allowed';
    public const STATUS_IGNORED = 'ignored';
    public const STATUS_VIOLATION = 'violation';

    public const TYPE_DEPENDENCY = 'dependency';
    public const TYPE_CYCLE = 'cycle';
    public const TYPE_STALE_IGNORE = 'stale_ignore';

    public Mode $mode;

    /**
     * @param array<string, ModuleConfig> $modules
     * @param list<Dependency>            $dependencies the dependencies between services of different modules
     * @param list<Violation>             $violations
     */
    public function __construct(
        string $mode = Mode::Enforce->value,
        public bool $preventCircularDependencies = false,
        public array $modules = [],
        public array $dependencies = [],
        public array $violations = [],
    ) {
        $this->mode = Mode::from($mode);
    }

    /**
     * @return list<string> the names of the modules that the given module depends on
     */
    public function getModuleDependencies(string $module): array
    {
        $modules = [];
        foreach ($this->dependencies as $dependency) {
            if ($dependency['from'] === $module) {
                $modules[$dependency['to']] = true;
            }
        }

        return array_map(strval(...), array_keys($modules));
    }

    /**
     * @return list<Dependency>
     */
    public function getDependenciesFrom(string $module): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => $d['from'] === $module));
    }

    /**
     * @return list<Dependency>
     */
    public function getDependenciesTo(string $module): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => $d['to'] === $module));
    }

    /**
     * @return list<Dependency> the dependencies that the baseline accepts
     */
    public function getIgnoredDependencies(): array
    {
        return array_values(array_filter($this->dependencies, static fn (array $d): bool => self::STATUS_IGNORED === $d['status']));
    }
}
