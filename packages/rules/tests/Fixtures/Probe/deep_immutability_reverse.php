<?php

declare(strict_types=1);

namespace Probe\DeepImmutability\Holders;

use Probe\DeepImmutability\DirtyA;
use Probe\DeepImmutability\DirtyB;

final readonly class ReverseDirtyHolder
{
    public function __construct(
        public DirtyB $dirtyBFirst,
        public DirtyA $dirtyASecond,
    ) {}
}
