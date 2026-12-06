<?php

declare(strict_types=1);

namespace Probe\Reassignment;

function mayThrow(): int
{
    return 1;
}

function straightLine(): void
{
    $a = 1;
    $a = 2;
    $a += 1;
    $b = null;
    $b ??= 1;
    ++$a;
    $a--;

    $arr = [1];
    $arr[] = 2;
    $arr['k'] = 3;
    unset($arr['k']);

    [$x, $y] = [1, 2];
    [$x, $z] = [3, 4];
}

function ifElseSplit(bool $cond): int
{
    if ($cond) {
        $v = 1;
    } else {
        $v = 2;
    }

    return $v;
}

function partialIfOverwrite(bool $cond): int
{
    if ($cond) {
        $v = 1;
    }
    $v = 2;

    return $v;
}

function tryCatchSplit(): int
{
    try {
        $v = mayThrow();
    } catch (\RuntimeException $e) {
        $v = 0;
    }

    return $v;
}

function tryCatchPreInitAndInTry(): int
{
    $a = 0;
    try {
        mayThrow();
    } catch (\RuntimeException $e) {
        $a = 1;
    }

    try {
        $b = 1;
        mayThrow();
    } catch (\RuntimeException $e) {
        $b = 2;
    }

    return $a + $b;
}

/**
 * @param list<int> $xs
 * @param list<array{int, int}> $pairs
 */
function loops(array $xs, array $pairs): int
{
    for ($i = 0; $i < 3; $i++) {
        $tmpFor = $i * 2;
    }

    $n = 0;
    while ($n < 3) {
        $tmpWhile = $n + 1;
        $n++;
    }

    $acc = 0;
    foreach ($xs as $x) {
        $tmpForeach = $x * 2;
        $acc += $tmpForeach;
    }

    $outer = 0;
    foreach ($xs as $outer) {
        $_ = $outer;
    }

    $sum = 0;
    foreach ($pairs as [$p1, $p2]) {
        $sum += $p1 + $p2;
    }

    return $acc + $outer + $sum;
}

/**
 * @param list<int> $xs
 */
function loopEdgeCases(bool $cond, array $xs): int
{
    if ($cond) {
        $maybeBefore = 1;
    }

    $total = 0;
    foreach ($xs as $x) {
        $maybeBefore = $x;
        $twiceInLoop = $x;
        $twiceInLoop = $x + 1;
        $total += $maybeBefore + $twiceInLoop;
    }

    return $total;
}

function paramReassign(int $p): int
{
    $p = $p + 1;

    return $p;
}

function closures(): void
{
    $captured = 1;
    $notCaptured = 1;

    $c1 = function (int $cp): int {
        $local = 1;
        $local = 2;
        $cp = 3;

        return $local + $cp;
    };

    $c2 = function () use ($captured): int {
        $captured = 2;

        return $captured;
    };

    $c3 = function (): int {
        $notCaptured = 2;

        return $notCaptured;
    };

    $fn = fn (int $ap): int => ($ap = 1) + ($captured = 2);
}
