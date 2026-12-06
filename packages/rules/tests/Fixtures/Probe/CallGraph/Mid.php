<?php

declare(strict_types=1);

namespace Probe\CallGraph;

final class Mid
{
    public ?Top $top = null;

    public function __construct(
        public readonly Leaf $leaf,
    ) {}

    public function step(): void
    {
        $this->leaf->mutate();
    }

    public function nestedWrite(): void
    {
        $this->leaf->publicProp = 1;
    }

    public function cycleB(): void
    {
        $this->top?->cycleA();
    }
}
