<?php

declare(strict_types=1);

namespace PhpstanFunctional\Attribute;

use Attribute;

/**
 * Declares that a property is an intentionally writable storage location.
 *
 * Static contract only: it has no runtime effect and does not lift native
 * readonly restrictions. Parameter targets are planned (design §6.2) but not
 * part of the MVP.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Mutable
{
    public function __construct(
        public string $reason,
    ) {}
}
