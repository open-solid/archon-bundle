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
 * A module can depend only on the modules that it imports.
 */
final class ImportRule implements DependencyRuleInterface
{
    public function check(ArchitectureDefinition $architecture, ModuleDefinition $from, ModuleDefinition $to, ServiceDependency $dependency): ?string
    {
        if ($architecture->canUse($from->name, $to->name)) {
            return null;
        }

        return \sprintf('module "%s" does not import module "%s"', $from->name, $to->name);
    }
}
