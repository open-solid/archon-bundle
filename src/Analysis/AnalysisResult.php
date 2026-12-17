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

namespace OpenSolid\ArchonBundle\Analysis;

use OpenSolid\ArchonBundle\Model\Dependency;
use OpenSolid\ArchonBundle\Model\Violation;

final readonly class AnalysisResult
{
    /**
     * @param list<Dependency> $dependencies cross-layer dependencies and same-layer violations, including ignored ones
     * @param list<Violation>  $violations
     */
    public function __construct(
        public array $dependencies = [],
        public array $violations = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function getViolationMessages(): array
    {
        return array_map(static fn (Violation $violation): string => $violation->message, $this->violations);
    }
}
