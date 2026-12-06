<?php

declare(strict_types=1);

namespace App\Legacy\ExplicitMutation;

final class Legacy
{
    private int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }
}
