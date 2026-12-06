<?php

declare(strict_types=1);

namespace App\Legacy\InvalidMutable;

use PhpstanFunctional\Attribute\Mutable;

final class Legacy
{
    #[Mutable]
    private readonly int $value;

    public function __construct()
    {
        $this->value = 1;
    }
}
