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

namespace OpenSolid\ArchonBundle\Analysis\Rule;

use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\ModuleDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;

/**
 * A rule for the dependency of a service on a service of another module.
 */
interface DependencyRuleInterface
{
    /**
     * @return string|null the reason why the dependency is not permitted, or null when the rule permits it
     */
    public function check(ArchitectureDefinition $architecture, ModuleDefinition $from, ModuleDefinition $to, ServiceDependency $dependency): ?string;
}
