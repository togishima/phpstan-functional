<?php

declare(strict_types=1);

namespace App\Domain\HiddenMutation;

use PhpstanFunctional\Attribute\Mutates;

final class Mid
{
    public ?Top $top = null;

    public function __construct(
        private Counter $counter,
    ) {}

    public function step(): void
    {
        $this->counter->increment(); // E
    }

    public function read(): int
    {
        return $this->counter->current();
    }

    #[Mutates(reason: 'Advance the counter')]
    public function advance(): void
    {
        $this->counter->increment();
    }

    public function cycleB(): void
    {
        $this->top?->cycleA();
    }

    public function loopB(): void
    {
        $this->top?->loopA(); // E
    }
}
