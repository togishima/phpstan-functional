<?php

declare(strict_types=1);

namespace App\Domain\NoMutablePropertyType\Config;

/** Not mutable by the defaults, so only reported through functional.mutableTypes. */
final class Registry
{
    public function __construct(public readonly int $size) {}
}

interface Clock {}

final class Holder
{
    public function __construct(
        public readonly Registry $registry, // E configured mutable
        public readonly Clock $clock,
        public readonly \DateTime $overridden,
    ) {}
}
