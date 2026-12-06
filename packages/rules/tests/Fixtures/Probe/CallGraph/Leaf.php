<?php

declare(strict_types=1);

namespace Probe\CallGraph;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Leaf
{
    #[Mutable(reason: 'state')]
    public int $publicProp = 0;

    #[Mutable(reason: 'count')]
    private int $count = 0;

    #[Mutates(reason: 'inc')]
    public function mutate(): void
    {
        $this->count++;
    }

    public function readOnly(): int
    {
        return $this->count;
    }
}
