<?php

declare(strict_types=1);

namespace App\Domain\HiddenMutation;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Counter
{
    #[Mutable(reason: 'Running total')]
    private int $count = 0;

    #[Mutates(reason: 'Count one more')]
    public function increment(): void
    {
        $this->count++;
    }

    public function current(): int
    {
        return $this->count;
    }

    // Unannotated direct write: functional.explicitMutation reports the write itself; for
    // hiddenMutation it only makes sneakyReset() a mutation seed.
    public function sneakyReset(): void
    {
        $this->count = 0;
    }
}
