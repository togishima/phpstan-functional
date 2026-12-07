<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\CyclesReverse;

/** Same dirty cycle with B declared (and analysed) first: B -> A -> B(DateTime). */
final readonly class ReverseHolder
{
    public function __construct(
        public DirtyB $dirtyB, // E
        public DirtyA $dirtyA, // E
    ) {}
}

final readonly class DirtyB
{
    public function __construct(public ?DirtyA $a, public \DateTime $at) {} // E direct
}

final readonly class DirtyA
{
    public function __construct(public ?DirtyB $b = null) {} // E via DirtyB::$at
}
