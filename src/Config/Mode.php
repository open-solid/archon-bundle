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

namespace OpenSolid\ArchonBundle\Config;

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
