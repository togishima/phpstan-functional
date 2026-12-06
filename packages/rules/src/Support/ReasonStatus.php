<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

/**
 * Outcome of validating the `reason` argument of #[Mutable] / #[Mutates].
 */
enum ReasonStatus
{
    case Valid;
    /** No `reason` argument at all. */
    case Missing;
    /** A known string that is empty or whitespace only. */
    case Blank;
    /** Not resolvable to exactly one constant string (unknown constant, non-string value, ...). */
    case Unresolved;
}
