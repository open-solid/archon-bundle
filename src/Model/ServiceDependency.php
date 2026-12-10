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
 * The dependency of one service on another service, as the container has it.
 */
final readonly class ServiceDependency
{
    /**
     * @param string       $source        the class of the service that has the dependency
     * @param string       $target        the class of the service that it depends on
     * @param list<string> $targetAliases the ids of the aliases that point to the target service
     */
    public function __construct(
        public string $source,
        public string $target,
        public array $targetAliases = [],
    ) {
    }
}
