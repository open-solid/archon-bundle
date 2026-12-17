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
 * Declares the layers of an application and the rules between them.
 *
 * @phpstan-import-type ArchitectureConfig from ArchitectureDefinition
 */
final class Architecture
{
    /** @var array<string, Layer> */
    private array $layers = [];
    private bool $preventCircularDependencies = false;
    /** @var array<string, true> */
    private array $coveredNamespaces = [];
    /** @var array<string, array{string, string}> */
    private array $ignored = [];

    public function layer(string $name): Layer
    {
        if ('' === $name) {
            throw new InvalidArchitectureException('A layer name cannot be empty.');
        }

        if (isset($this->layers[$name])) {
            throw new InvalidArchitectureException(\sprintf('Layer "%s" is already defined.', $name));
        }

        return $this->layers[$name] = new Layer($this, $name);
    }

    /**
     * Rejects dependency cycles between layers.
     */
    public function preventCircularDependencies(bool $prevent = true): static
    {
        $this->preventCircularDependencies = $prevent;

        return $this;
    }

    /**
     * Rejects services that are in no layer.
     *
     * Each service with a class in one of the given namespaces must be in a
     * layer. Without this, a new directory outside all layers gets no checks.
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
        $layers = [];
        $namespaces = [];

        foreach ($this->layers as $name => $layer) {
            $namespace = $layer->getNamespace();

            if (null !== $namespace) {
                if (isset($namespaces[$namespace])) {
                    throw new InvalidArchitectureException(\sprintf('Layers "%s" and "%s" use the same namespace "%s".', $namespaces[$namespace], $name, $namespace));
                }

                $namespaces[$namespace] = $name;
            }

            $layers[$name] = [
                'namespace' => $namespace,
                'can_use' => $layer->getAllowedLayers(),
                'isolated' => $layer->isIsolated(),
            ];
        }

        foreach ($layers as $name => $config) {
            foreach ($config['can_use'] as $target) {
                if ($target === (string) $name) {
                    throw new InvalidArchitectureException(\sprintf('Layer "%s" cannot reference itself.', $name));
                }

                if (isset($namespaces[$target])) {
                    continue;
                }

                $pos = strrpos($target, '\\');
                $short = false === $pos ? $target : substr($target, $pos + 1);
                if (!isset($layers[$short]) || (false !== $pos && null !== $layers[$short]['namespace'])) {
                    throw new InvalidArchitectureException(\sprintf('Layer "%s" references the unknown layer "%s".', $name, $target));
                }
            }
        }

        return [
            'layers' => $layers,
            'prevent_circular_dependencies' => $this->preventCircularDependencies,
            'ignored' => array_values($this->ignored),
            'covered_namespaces' => array_map(strval(...), array_keys($this->coveredNamespaces)),
        ];
    }
}
