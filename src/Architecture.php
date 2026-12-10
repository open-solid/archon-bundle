<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle;

use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;

/**
 * Declares the modules of an application and the rules between them.
 *
 * A module is internal by default. Other modules can use only the
 * namespaces that the module exports.
 */
final class Architecture
{
    /** @var array<string, Module> */
    private array $modules = [];
    private bool $preventCircularDependencies = false;

    public function module(string $name): Module
    {
        if ('' === $name) {
            throw new InvalidArchitectureException('A module name cannot be empty.');
        }

        if (isset($this->modules[$name])) {
            throw new InvalidArchitectureException(\sprintf('Module "%s" is already defined.', $name));
        }

        return $this->modules[$name] = new Module($this, $name);
    }

    /**
     * Rejects dependency cycles between modules.
     */
    public function preventCircularDependencies(bool $prevent = true): static
    {
        $this->preventCircularDependencies = $prevent;

        return $this;
    }

    /**
     * @return array{
     *     modules: array<string, array{namespace: string, imports: list<string>, exports: list<string>}>,
     *     prevent_circular_dependencies: bool,
     * }
     *
     * @internal
     */
    public function toArray(): array
    {
        $modules = [];
        $namespaces = [];

        foreach ($this->modules as $name => $module) {
            $namespace = $module->getNamespace();

            if (null === $namespace) {
                throw new InvalidArchitectureException(\sprintf('Module "%s" has no namespace. Call "->namespace()" on it.', $name));
            }

            if (isset($namespaces[$namespace])) {
                throw new InvalidArchitectureException(\sprintf('Modules "%s" and "%s" use the same namespace "%s".', $namespaces[$namespace], $name, $namespace));
            }

            $namespaces[$namespace] = $name;

            foreach ($module->getImports() as $import) {
                if ($import === $name) {
                    throw new InvalidArchitectureException(\sprintf('Module "%s" cannot import itself.', $name));
                }

                if (!isset($this->modules[$import])) {
                    throw new InvalidArchitectureException(\sprintf('Module "%s" imports the unknown module "%s".', $name, $import));
                }
            }

            $modules[$name] = [
                'namespace' => $namespace,
                'imports' => $module->getImports(),
                'exports' => $module->getExports(),
            ];
        }

        return [
            'modules' => $modules,
            'prevent_circular_dependencies' => $this->preventCircularDependencies,
        ];
    }
}
