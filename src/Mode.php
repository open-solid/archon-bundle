<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle;

/**
 * What the bundle does when it finds a violation.
 */
enum Mode: string
{
    /** The container does not compile. */
    case Enforce = 'enforce';

    /** The container compiles. The "debug:architecture" command shows the violations. */
    case Report = 'report';
}
