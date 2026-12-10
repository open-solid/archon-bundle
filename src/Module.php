<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle;

use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;

/**
 * Declares one module: its namespace, its imports and its exports.
 */
final class Module
{
    private ?string $namespace = null;
    /** @var array<string, true> */
    private array $imports = [];
    /** @var array<string, true> */
    private array $exports = [];

    /**
     * @internal use Architecture::module()
     */
    public function __construct(
        private readonly Architecture $architecture,
        private readonly string $name,
    ) {
    }

    /**
     * Sets the root namespace of the module.
     */
    public function namespace(string $namespace): static
    {
        $namespace = trim($namespace, '\\');

        if ('' === $namespace) {
            throw new InvalidArchitectureException(\sprintf('The namespace of module "%s" cannot be empty.', $this->name));
        }

        $this->namespace = $namespace;

        return $this;
    }

    /**
     * Names the modules that this module can use.
     */
    public function imports(string ...$modules): static
    {
        foreach ($modules as $module) {
            $this->imports[$module] = true;
        }

        return $this;
    }

    /**
     * Names the namespaces or classes that other modules can use.
     *
     * Each name is relative to the module namespace.
     */
    public function exports(string ...$namespaces): static
    {
        foreach ($namespaces as $namespace) {
            $namespace = trim($namespace, '\\');

            if ('' === $namespace) {
                throw new InvalidArchitectureException(\sprintf('An export of module "%s" cannot be empty.', $this->name));
            }

            $this->exports[$namespace] = true;
        }

        return $this;
    }

    /**
     * Starts the declaration of the next module.
     */
    public function module(string $name): self
    {
        return $this->architecture->module($name);
    }

    /**
     * Rejects dependency cycles between modules.
     */
    public function preventCircularDependencies(bool $prevent = true): Architecture
    {
        return $this->architecture->preventCircularDependencies($prevent);
    }

    /**
     * Accepts a known violation: the dependency of one class on another class.
     *
     * @param class-string $source
     * @param class-string $target
     *
     * @see Architecture::ignore()
     */
    public function ignore(string $source, string $target): Architecture
    {
        return $this->architecture->ignore($source, $target);
    }

    /**
     * @internal
     */
    public function getNamespace(): ?string
    {
        return $this->namespace;
    }

    /**
     * @return list<string>
     *
     * @internal
     */
    public function getImports(): array
    {
        return array_map(strval(...), array_keys($this->imports));
    }

    /**
     * @return list<string>
     *
     * @internal
     */
    public function getExports(): array
    {
        return array_map(strval(...), array_keys($this->exports));
    }
}
