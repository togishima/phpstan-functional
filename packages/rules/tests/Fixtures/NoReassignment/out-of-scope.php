<?php

declare(strict_types=1);

namespace Vendor\Legacy\NoReassignment;

function reassigns(int $p): int
{
    $a = 1;
    $a = 2;
    $a += 1;
    $p = $p + $a;
    if ($p > 0) {
        $v = 1;
    }
    $v = 2;

    return $v + $p;
}
