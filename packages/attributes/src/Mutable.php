<?php

declare(strict_types=1);

namespace PhpstanFunctional\Attribute;

use Attribute;

/**
 * Declares an intentionally mutable storage location or argument.
 *
 * - On a property: the property is intentionally writable (functional.requireReadonly,
 *   functional.explicitMutation) and may hold a mutable object
 *   (functional.noMutablePropertyType).
 * - On a parameter (since v0.2, design §6.2): the function intentionally modifies the
 *   argument (functional.immutableParameter). On a promoted constructor parameter it
 *   applies to both the property and the parameter.
 *
 * Static contract only: it has no runtime effect and does not lift native
 * readonly restrictions.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class Mutable
{
    public function __construct(
        public string $reason,
    ) {}
}
