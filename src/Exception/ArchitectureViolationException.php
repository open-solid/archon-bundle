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

namespace OpenSolid\ArchonBundle\Exception;

/**
 * The service container breaks one or more architecture rules.
 */
final class ArchitectureViolationException extends \LogicException
{
    /**
     * @param non-empty-list<string> $violations
     */
    public function __construct(
        private readonly array $violations,
    ) {
        $lines = [];
        foreach ($violations as $i => $violation) {
            $lines[] = \sprintf('  %d. %s', $i + 1, $violation);
        }

        parent::__construct(\sprintf("Architecture violations found (%d):\n\n%s\n", \count($violations), implode("\n", $lines)));
    }

    /**
     * @return non-empty-list<string>
     */
    public function getViolations(): array
    {
        return $this->violations;
    }
}
