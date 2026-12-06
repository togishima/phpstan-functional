<?php

declare(strict_types=1);

namespace Shop\Domain;

final class Totals
{
    public const int SCALE = 100;

    /**
     * @param list<Money> $amounts
     */
    public static function sum(array $amounts, string $currency): Money
    {
        return array_reduce(
            $amounts,
            static fn (Money $carry, Money $item): Money => $carry->add($item),
            new Money(0, $currency),
        );
    }
}
