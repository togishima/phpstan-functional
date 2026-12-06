<?php

declare(strict_types=1);

namespace Probe;

trait Counts
{
    private int $counter = 0;

    public function bump(): void
    {
        $this->counter++;
    }
}

final class UsesCountsA
{
    use Counts;
}

final class UsesCountsB
{
    use Counts;
}
