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

final readonly class Violation
{
    private function __construct(
        public ViolationType $type,
        public string $message,
        public ?string $source = null,
        public ?string $target = null,
    ) {
    }

    public static function dependency(Dependency $dependency): self
    {
        return new self(
            ViolationType::Dependency,
            \sprintf('"%s" cannot depend on "%s": %s.', $dependency->source, $dependency->target, $dependency->reason),
            $dependency->source,
            $dependency->target,
        );
    }

    /**
     * @param list<string> $cycle the names of the modules, with the first module again at the end
     */
    public static function cycle(array $cycle): self
    {
        return new self(ViolationType::Cycle, \sprintf('Circular dependency between modules: %s.', implode(' -> ', $cycle)));
    }

    public static function uncovered(string $class): self
    {
        return new self(ViolationType::Uncovered, \sprintf('"%s" is in no module. Add its namespace to a module.', $class), $class);
    }

    public static function staleIgnore(string $source, string $target): self
    {
        return new self(
            ViolationType::StaleIgnore,
            \sprintf('The ignored dependency of "%s" on "%s" is not a violation. Remove it from the baseline.', $source, $target),
            $source,
            $target,
        );
    }

    /**
     * @return array{type: value-of<ViolationType>, message: string, source: ?string, target: ?string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'message' => $this->message,
            'source' => $this->source,
            'target' => $this->target,
        ];
    }
}
