<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

enum MutabilityKind
{
    case Immutable;
    case Mutable;
    /** Cannot be classified: mixed/object, interfaces, classes without immutability evidence, ... */
    case Unknown;
}
