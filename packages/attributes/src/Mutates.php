<?php

declare(strict_types=1);

namespace PhpstanFunctional\Attribute;

use Attribute;

/**
 * Declares that a method intentionally mutates the state of its own object.
 *
 * Static contract only: it has no runtime effect. It does not replace
 * #[Mutable] on the written property.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Mutates
{
    public function __construct(
        public string $reason,
    ) {}
}
