<?php

declare(strict_types=1);

namespace App\Infrastructure\ImmutableParameter;

final class Thing
{
    public int $count = 0;
}

function write(Thing $thing): void
{
    $thing->count = 1;
    $f = fn (Thing $t) => $t->count = 2;
}
