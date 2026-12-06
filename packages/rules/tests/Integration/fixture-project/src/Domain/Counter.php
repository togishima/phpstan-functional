<?php

declare(strict_types=1);

namespace App\Domain;

use PhpstanFunctional\Attribute\Mutable;

final class Counter
{
    public int $plain = 0;

    #[Mutable(reason: 'Counter is an intentionally stateful accumulator')]
    private int $count = 0;

    public function __construct(
        public string $label,
    ) {}

    #[\PhpstanFunctional\Attribute\Mutates(reason: 'Record one event')]
    public function increment(): int
    {
        return ++$this->count;
    }
}
