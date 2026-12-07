<?php

declare(strict_types=1);

namespace App\Domain\HiddenMutation;

use Vendorish\HiddenMutation\Relay;

final class UsesRelay
{
    public function __construct(
        private Relay $relay,
    ) {}

    public function run(): void
    {
        $this->relay->forward(); // E
    }
}
