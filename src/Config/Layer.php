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

final class Layer
{
    private ?string $namespace = null;
    /** @var array<string, true> */
    private array $allowed = [];
    private bool $isolated = false;

    /**
     * @internal use Architecture::layer()
     */
    public function __construct(
        private readonly Architecture $architecture,
        private readonly string $name,
    ) {
    }

    /**
     * Sets the root namespace of the layer.
     */
    public function namespace(string $namespace): static
    {
        $namespace = trim($namespace, '\\');

        if ('' === $namespace) {
            throw new InvalidArchitectureException(\sprintf('The namespace of layer "%s" cannot be empty.', $this->name));
        }

        $this->namespace = $namespace;

        return $this;
    }

    /**
     * Allows direct dependencies by layer name or full layer namespace.
     *
     * @param string|list<string> ...$layers
     */
    public function canUse(string|array ...$layers): static
    {
        foreach ($layers as $names) {
            foreach ((array) $names as $name) {
                $this->allowed[trim($name, '\\')] = true;
            }
        }

        return $this;
    }

    /**
     * Limits short layer names and implicit same-layer access to the current module.
     */
    public function isolated(): static
    {
        $this->isolated = true;

        return $this;
    }

    /**
     * @internal
     */
    public function isIsolated(): bool
    {
        return $this->isolated;
    }

    /**
     * Starts the declaration of the next layer.
     */
    public function layer(string $name): self
    {
        return $this->architecture->layer($name);
    }

    /**
     * Rejects dependency cycles between layers.
     */
    public function preventCircularDependencies(bool $prevent = true): Architecture
    {
        return $this->architecture->preventCircularDependencies($prevent);
    }

    /**
     * Rejects services that are in no layer.
     *
     * @see Architecture::preventUncoveredServices()
     */
    public function preventUncoveredServices(string $namespace, string ...$namespaces): Architecture
    {
        return $this->architecture->preventUncoveredServices($namespace, ...array_values($namespaces));
    }

    /**
     * Accepts a known violation: the dependency of one class on another class.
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
    public function getAllowedLayers(): array
    {
        return array_map(strval(...), array_keys($this->allowed));
    }
}
