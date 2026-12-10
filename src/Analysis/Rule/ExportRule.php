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
 * A module can use only the exports of another module.
 *
 * A service is exported when its class is exported, or when an exported
 * alias points to it. Thus a module can export an interface and keep the
 * implementation internal.
 */
final class ExportRule implements DependencyRuleInterface
{
    public function check(ArchitectureDefinition $architecture, ModuleDefinition $from, ModuleDefinition $to, ServiceDependency $dependency): ?string
    {
        if ($to->exports($dependency->target)) {
            return null;
        }

        foreach ($dependency->targetAliases as $alias) {
            if ($to->exports($alias)) {
                return null;
            }
        }

        return \sprintf('module "%s" does not export it', $to->name);
    }
}
