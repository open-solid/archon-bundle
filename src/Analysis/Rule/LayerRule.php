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
use OpenSolid\ArchonBundle\Model\LayerDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;

/**
 * Checks layer permissions and optional module boundaries of the source layer.
 */
final class LayerRule implements DependencyRuleInterface
{
    public function check(ArchitectureDefinition $architecture, LayerDefinition $from, LayerDefinition $to, ServiceDependency $dependency): ?string
    {
        $allowed = $from === $to || \in_array($to->name, $from->canUse, true);
        if ($allowed && (!$from->isolated || $from->moduleOf($dependency->source) === $to->moduleOf($dependency->target))) {
            return null;
        }

        $root = $to->rootOf($dependency->target);
        if (str_contains($root, '\\') && \in_array($root, $from->canUse, true)) {
            return null;
        }

        if ($allowed) {
            return \sprintf('isolated layer "%s" cannot use "%s" outside its module', $from->name, $root);
        }

        return \sprintf('layer "%s" cannot use layer "%s"', $from->name, $to->name);
    }
}
