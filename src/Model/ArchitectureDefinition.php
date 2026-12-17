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

namespace OpenSolid\ArchonBundle\Model;

/**
 * The declared architecture: the layers and the rules between them.
 *
 * @phpstan-type LayerConfig array{namespace: ?string, can_use: list<string>, isolated: bool}
 * @phpstan-type ArchitectureConfig array{layers: array<string, LayerConfig>, prevent_circular_dependencies: bool, ignored: list<array{string, string}>, covered_namespaces: list<string>}
 */
final class ArchitectureDefinition
{
    /** @var array<string, LayerDefinition> */
    public readonly array $layers;

    /** @var array<string, LayerDefinition> namespace => layer */
    private readonly array $layersByNamespace;

    /** @var array<string, true> */
    private readonly array $coveredIndex;

    /** @var array<string, LayerDefinition|false> namespace of a class => the layer that owns it */
    private array $owners = [];

    /** @var array<string, bool> namespace of a class => its classes must be in a layer */
    private array $covered = [];

    /** @var array<string, LayerDefinition> */
    private readonly array $layersBySegment;

    /**
     * @param iterable<LayerDefinition>   $layers
     * @param list<array{string, string}> $ignored           the accepted violations, each as a source class and a target class
     * @param list<string>                $coveredNamespaces the namespaces in which each service must be in a layer
     */
    public function __construct(
        iterable $layers = [],
        public readonly bool $preventCircularDependencies = false,
        public readonly array $ignored = [],
        public readonly array $coveredNamespaces = [],
    ) {
        $byName = $byNamespace = $bySegment = [];
        foreach ($layers as $layer) {
            $byName[$layer->name] = $layer;
            if (null === $layer->namespace) {
                $bySegment[$layer->name] = $layer;
            } else {
                $byNamespace[$layer->namespace] = $layer;
            }
        }
        $this->layers = $byName;
        $this->layersByNamespace = $byNamespace;
        $this->layersBySegment = $bySegment;
        $this->coveredIndex = array_fill_keys($coveredNamespaces, true);
    }

    /**
     * @param ArchitectureConfig $config
     */
    public static function fromArray(array $config): self
    {
        $layers = [];
        foreach ($config['layers'] as $name => $layer) {
            $layers[] = new LayerDefinition((string) $name, $layer['namespace'], $layer['can_use'], $layer['isolated']);
        }

        return new self($layers, $config['prevent_circular_dependencies'], $config['ignored'], $config['covered_namespaces']);
    }

    public function layerOf(string $class): ?LayerDefinition
    {
        if (false === $pos = strrpos($class, '\\')) {
            return null;
        }

        $namespace = substr($class, 0, $pos);

        return ($this->owners[$namespace] ??= $this->resolveLayer($namespace) ?? false) ?: null;
    }

    private function resolveLayer(string $namespace): ?LayerDefinition
    {
        // Explicit namespace roots take precedence over layer names.
        if ($this->layersByNamespace && null !== $layer = self::findByNamespace($namespace, $this->layersByNamespace)) {
            return $layer;
        }

        foreach (array_reverse(explode('\\', $namespace)) as $segment) {
            if (isset($this->layersBySegment[$segment])) {
                return $this->layersBySegment[$segment];
            }
        }

        return null;
    }

    /**
     * Tells if a class must be in a layer.
     */
    public function mustCover(string $class): bool
    {
        if (!$this->coveredIndex) {
            return false;
        }

        if (isset($this->coveredIndex[$class])) {
            return true;
        }

        if (false === $pos = strrpos($class, '\\')) {
            return false;
        }

        $namespace = substr($class, 0, $pos);

        return $this->covered[$namespace] ??= null !== self::findByNamespace($namespace, $this->coveredIndex);
    }

    /**
     * Finds the entry of a namespace or of its nearest parent namespace.
     *
     * The search examines one array key for each level of the namespace.
     * The number of entries has no effect on the search time.
     *
     * @template T
     *
     * @param array<string, T> $index namespace => entry
     *
     * @return T|null
     */
    private static function findByNamespace(string $namespace, array $index): mixed
    {
        while (!isset($index[$namespace])) {
            if (false === $pos = strrpos($namespace, '\\')) {
                return null;
            }

            $namespace = substr($namespace, 0, $pos);
        }

        return $index[$namespace];
    }
}
