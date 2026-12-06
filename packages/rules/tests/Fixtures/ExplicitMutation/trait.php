<?php

declare(strict_types=1);

namespace App\Domain\ExplicitMutation;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

trait CountsEvents
{
    #[Mutable(reason: 'Event counter')]
    private int $events = 0;

    #[Mutates(reason: 'Record one event')]
    public function record(): void
    {
        $this->events++;
    }

    public function sneakyRecord(): void
    {
        $this->events++; // Ex2 once per using class
    }
}

final class FirstUser
{
    use CountsEvents;
}

final class SecondUser
{
    use CountsEvents;
}
