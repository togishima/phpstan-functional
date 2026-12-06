<?php

declare(strict_types=1);

namespace Probe\CallGraph;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

interface Repo
{
    public function save(): void;
}

final class InMemoryRepo implements Repo
{
    #[Mutable(reason: 'store')]
    private int $saved = 0;

    #[Mutates(reason: 'persist')]
    public function save(): void
    {
        $this->saved++;
    }
}
