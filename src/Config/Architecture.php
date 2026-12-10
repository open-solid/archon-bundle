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

namespace OpenSolid\ArchonBundle\Config;

use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;

/**
 * Declares the modules of an application and the rules between them.
 *
 * A module is internal by default. Other modules can use only the
 * namespaces that the module exports.
 *
 * @phpstan-import-type ArchitectureConfig from ArchitectureDefinition
 */
final class Architecture
{
    /** @var array<string, Module> */
    private array $modules = [];
    private bool $preventCircularDependencies = false;
    /** @var array<string, true> */
    private array $coveredNamespaces = [];
    /** @var array<string, array{string, string}> */
    private array $ignored = [];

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
     * Rejects services that are in no module.
     *
     * Each service with a class in one of the given namespaces must be in a
     * module. Without this, a new directory outside all modules gets no checks.
     */
    public function preventUncoveredServices(string $namespace, string ...$namespaces): static
    {
        foreach ([$namespace, ...array_values($namespaces)] as $name) {
            $name = trim($name, '\\');

            if ('' === $name) {
                throw new InvalidArchitectureException('A namespace for the uncovered services check cannot be empty.');
            }

            $this->coveredNamespaces[$name] = true;
        }

        return $this;
    }

    /**
     * Accepts a known violation: the dependency of one class on another class.
     *
     * Use this as a baseline when you add the bundle to an existing application.
     * An entry that is not a violation is an error, thus the baseline stays current.
     *
     * @param string $source the class of the service that has the dependency
     * @param string $target the class of the service that it depends on
     */
    public function ignore(string $source, string $target): static
    {
        $source = ltrim($source, '\\');
        $target = ltrim($target, '\\');

        if ('' === $source || '' === $target) {
            throw new InvalidArchitectureException('An ignored dependency needs a source class and a target class.');
        }

        $this->ignored[$source."\0".$target] = [$source, $target];

        return $this;
    }

    /**
     * @return ArchitectureConfig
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

            foreach (array_keys($module->getImports()) as $import) {
                $import = (string) $import;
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
            'ignored' => array_values($this->ignored),
            'covered_namespaces' => array_map(strval(...), array_keys($this->coveredNamespaces)),
        ];
    }
}
