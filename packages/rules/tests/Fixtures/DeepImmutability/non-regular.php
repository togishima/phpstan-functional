<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\NonRegular;

/**
 * Non-regular recursion: every level is a new type (Wrap<list<T>>), so cycle detection
 * never fires; the depth cap ends the walk with a deterministic Unknown.
 *
 * @template T
 */
final readonly class Wrap
{
    /**
     * @param T $value
     * @param Wrap<list<T>>|null $next
     */
    public function __construct(public mixed $value, public ?Wrap $next = null) {} // E
}

final readonly class WrapHolder
{
    /**
     * @param Wrap<int> $clean
     * @param Wrap<\DateTime> $dirty
     */
    public function __construct(
        public Wrap $clean, // E depth cap
        public Wrap $dirty, // E mutable before the cap
    ) {}
}
