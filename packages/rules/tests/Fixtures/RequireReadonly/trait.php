<?php

declare(strict_types=1);

namespace App\Domain;

trait HasCounter
{
    private int $counter = 0;
}

final class UsesTrait
{
    use HasCounter;
}
