<?php

declare(strict_types=1);

namespace App\Infrastructure\NoMutablePropertyType;

final class Holder
{
    public function __construct(public readonly \DateTime $at) {}
}
