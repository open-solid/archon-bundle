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
 * One declared layer.
 */
final readonly class LayerDefinition
{
    /**
     * @param list<string> $canUse
     */
    public function __construct(
        public string $name,
        public ?string $namespace = null,
        public array $canUse = [],
        public bool $isolated = false,
    ) {
    }

    /**
     * Returns the exact layer root, including the module namespace.
     */
    public function rootOf(string $class): string
    {
        if (null !== $this->namespace) {
            return $this->namespace;
        }

        $pos = strrpos($class, '\\'.$this->name.'\\');

        return false === $pos ? $this->name : substr($class, 0, $pos + 1 + \strlen($this->name));
    }

    public function moduleOf(string $class): string
    {
        $root = $this->rootOf($class);

        return substr($root, 0, (int) strrpos($root, '\\'));
    }
}
