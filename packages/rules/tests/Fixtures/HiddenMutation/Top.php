<?php

declare(strict_types=1);

namespace App\Domain\HiddenMutation;

use PhpstanFunctional\Attribute\Mutates;

final class Top
{
    public function __construct(
        private Mid $mid,
        private Counter $counter,
    ) {}

    public function entry(): void
    {
        $this->mid->step(); // E
    }

    public function pureEntry(): int
    {
        return $this->mid->read();
    }

    #[Mutates(reason: 'Drive the pipeline')]
    public function annotatedEntry(): void
    {
        $this->mid->step();
    }

    public function reset(): void
    {
        $this->counter->sneakyReset(); // E
    }

    // Mutual recursion without any mutation: terminates, silent.
    public function cycleA(): void
    {
        $this->mid->cycleB();
    }

    // Mutual recursion with a mutation on one side: both callers reported once.
    public function loopA(): void
    {
        $this->mid->loopB(); // E
        $this->counter->increment(); // E
    }
}
