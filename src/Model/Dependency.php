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
 * The dependency of a service of one module on a service of another module.
 */
final readonly class Dependency
{
    /**
     * @param string  $from   the name of the module of the source
     * @param string  $to     the name of the module of the target
     * @param ?string $reason why the rules do not permit the dependency
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $source,
        public string $target,
        public DependencyStatus $status,
        public ?string $reason = null,
    ) {
    }

    /**
     * @return array{from: string, to: string, source: string, target: string, status: value-of<DependencyStatus>}
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'source' => $this->source,
            'target' => $this->target,
            'status' => $this->status->value,
        ];
    }
}
