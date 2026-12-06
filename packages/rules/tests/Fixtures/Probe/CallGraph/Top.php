<?php

declare(strict_types=1);

namespace Probe\CallGraph;

final class Top
{
    public function __construct(
        public readonly Mid $mid,
    ) {}

    public function entry(): void
    {
        $this->mid->step();
    }

    public function cycleA(): void
    {
        $this->mid->cycleB();
    }

    public function viaInterface(Repo $repo): void
    {
        $repo->save();
    }

    public function dynamicCalls(string $method, callable $fn): void
    {
        $this->{$method}();
        $fn();
    }
}
