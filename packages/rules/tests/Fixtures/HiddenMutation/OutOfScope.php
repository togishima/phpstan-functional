<?php

declare(strict_types=1);

namespace Vendorish\HiddenMutation;

use App\Domain\HiddenMutation\Counter;

// Outside functional.includeNamespaces: never reported, but its summaries still propagate.
final class Relay
{
    public function __construct(
        private Counter $counter,
    ) {}

    public function forward(): void
    {
        $this->counter->increment();
    }

    public function nested(Holder $h): void
    {
        $h->counter = new Counter();
    }
}

final class Holder
{
    public function __construct(
        public Counter $counter,
    ) {}
}
