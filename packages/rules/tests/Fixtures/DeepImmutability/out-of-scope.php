<?php

declare(strict_types=1);

namespace Vendor\DeepImmutability;

/** @template T */
final readonly class Box
{
    /** @param T $value */
    public function __construct(public mixed $value) {}
}

final readonly class Holder
{
    /** @param Box<\DateTime> $box */
    public function __construct(public Box $box, public \Closure $closure) {}
}
