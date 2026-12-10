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

enum DependencyStatus: string
{
    /** The rules permit the dependency. */
    case Allowed = 'allowed';

    /** The rules do not permit the dependency, but the baseline accepts it. */
    case Ignored = 'ignored';

    /** The rules do not permit the dependency. */
    case Violation = 'violation';
}
