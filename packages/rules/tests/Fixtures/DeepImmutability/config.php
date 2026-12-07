<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\Config;

/** @template T */
final readonly class Box
{
    /** @param T $value */
    public function __construct(public mixed $value) {}
}

interface Clock {}

/** Not final: unknown unless configured. */
class Registry {}

final readonly class Holder
{
    /**
     * @param Box<Clock> $clock
     * @param Box<\DateTime> $date
     * @param Box<Registry> $registry
     */
    public function __construct(
        public Box $clock,
        public Box $date,
        public Box $registry, // E configured mutable
    ) {}
}
