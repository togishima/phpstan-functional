<?php

declare(strict_types=1);

namespace App\Domain\NoReference;

function increment(int &$value): void // E
{
    $value++;
}

function &registry(): array // E
{
    static $registry = [];

    return $registry;
}

function variadic(int ...$values): int
{
    return array_sum($values);
}

function variadicByReference(int &...$values): void {} // E

final class Holder
{
    /** @var list<int> */
    private array $items = [];

    public function byValue(int $value): int
    {
        return $value;
    }

    public function byReference(array &$items): void {} // E

    public function &itemsByReference(): array // E
    {
        return $this->items;
    }

    public function mixed(int $a, int &$b, int &$c): void {} // Ex2

    public function body(array $input): array
    {
        $copy = $input;
        $alias = &$copy; // E
        $this->items = &$input; // E reference assignment to a property (noReference, not explicitMutation)
        foreach ($input as &$value) { // E
        }
        foreach ($input as $key => &$keyed) { // E
        }
        foreach ($input as [$first, &$second]) { // E
        }
        foreach ($input as $plain) {
        }
        $closure = function () use (&$copy, $input): void {}; // E
        $byValue = function () use ($copy): void {};
        $closureParam = function (array &$xs): void {}; // E
        $arrow = fn (int &$x): int => $x; // E
        $arrowReturn = fn &(array $xs): array => $xs; // E
        [&$a, $b] = $input; // E
        list(, &$c) = $input; // E
        $array = [&$copy, $input]; // E

        // Out of scope for the MVP: passing to a by-reference parameter of a callee.
        sort($copy);
        preg_match('/x/', 'x', $matches);

        return $copy;
    }
}

final class Hooked
{
    /** @var list<int> */
    private array $backing = [];

    /** @var list<int> */
    public array $items {
        &get => $this->backing; // E
    }
}
