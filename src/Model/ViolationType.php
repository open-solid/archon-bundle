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

enum ViolationType: string
{
    /** A dependency that the rules do not permit. */
    case Dependency = 'dependency';

    /** A circular dependency between modules. */
    case Cycle = 'cycle';

    /** A service that is in no module. */
    case Uncovered = 'uncovered';

    /** A baseline entry that is not a violation. */
    case StaleIgnore = 'stale_ignore';
}
