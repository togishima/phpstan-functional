<?php

declare(strict_types=1);

namespace App\Legacy\NoReference;

function increment(int &$value): void
{
    $value++;
}
