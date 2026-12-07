<?php

declare(strict_types=1);

namespace App\Domain\NoReassignment;

function mayThrow(): int
{
    return 1;
}

/** @param array<string, int> $map */
function straightLine(array $map): int
{
    $a = 1;
    $a = 2; // E
    $a += 1; // E
    $b = null;
    $b ??= 1; // E
    ++$a; // E
    $a--; // E
    $c = 'x';
    $c .= 'y'; // E

    $arr = [1];
    $arr[] = 2; // E
    $arr['k'] = 3; // E
    $arr['n']['m'] = 4; // E
    unset($arr['k']); // E
    $arr[0]++; // E

    [$x, $y] = [1, 2];
    [$x, $z] = [3, 4]; // E
    ['a' => $k1, 'b' => [$k2, $a]] = ['a' => 1, 'b' => [2, 3]]; // E

    $gone = 1;
    unset($gone); // E

    $fresh = $map['k'] ?? 0;
    $undefinedCoalesce ??= 5;

    return $a + $b + $arr[0] + $x + $y + $z + $k1 + $k2 + $fresh + $undefinedCoalesce + strlen($c);
}

/**
 * @param list<int> $xs
 * @param array<string, int> $map
 */
function parameters(int $p, array $xs, array $map, \ArrayAccess $bag, Box $box): int
{
    $p = $p + 1; // E
    $xs[] = 3; // E
    unset($map['k']); // E
    $bag['k'] = 1;
    $box->value = 2;

    return $p + count($xs) + count($map);
}

final class Box
{
    public int $value = 0;

    public function method(int $n): int
    {
        $n *= 2; // E
        $this->value = $n;

        return $n;
    }
}

function ifElseSplit(bool $cond): int
{
    if ($cond) {
        $v = 1;
    } else {
        $v = 2;
    }

    $m = match ($cond) {
        true => 1,
        false => 2,
    };

    return $v + $m;
}

function partialIfOverwrite(bool $cond): int
{
    if ($cond) {
        $v = 1;
    }
    $v = 2; // E

    return $v;
}

function tryCatchSplit(): int
{
    try {
        $v = mayThrow();
    } catch (\RuntimeException) {
        $v = 0;
    }

    return $v;
}

function tryCatchOverwrite(): int
{
    $a = 0;
    try {
        mayThrow();
    } catch (\RuntimeException) {
        $a = 1; // E
    }

    try {
        $b = 1;
        mayThrow();
    } catch (\RuntimeException) {
        $b = 2; // E
    }

    return $a + $b;
}

/**
 * @param list<int> $xs
 * @param list<list<int>> $rows
 */
function loops(array $xs, array $rows, bool $cond): int
{
    $acc = 0;
    foreach ($xs as $x) {
        $double = $x * 2;
        $acc += $double; // E
    }

    $n = 0;
    while ($n < 3) {
        $tmp = $n + 1;
        $n++; // E
    }

    do {
        $once = $n;
    } while ($once < 0);

    for ($i = 0; $i < 3; $i++) { // E
        $square = $i * $i;
    }

    $sum = 0;
    foreach ($rows as $row) {
        $rowTotal = 0;
        foreach ($row as $cell) {
            $scaled = $cell * 10;
            $rowTotal += $scaled; // E
        }
        $sum = $sum + $rowTotal; // E
    }

    foreach ($xs as $x2) {
        $twice = $x2;
        $twice = $x2 + 1; // E
    }

    if ($cond) {
        $maybeBefore = 1;
    }
    foreach ($xs as $x3) {
        $maybeBefore = $x3; // E
    }

    foreach ($xs as $x4) {
        if ($cond) {
            $loopLocal = 1;
        }
        $loopLocal = 2; // fail-open: loop-local partial-if overwrite (documented)
    }

    $h = [1, 2];
    while (($line = array_pop($h)) !== null) {
        $len = $line;
    }

    return $acc + $n + $sum + ($tmp ?? 0) + ($square ?? 0) + ($twice ?? 0) + ($maybeBefore ?? 0) + ($len ?? 0) + ($loopLocal ?? 0);
}

/**
 * @param list<int> $xs
 * @param array<string, int> $map
 * @param list<array{int, int}> $pairs
 */
function foreachTargets(array $xs, array $map, array $pairs): int
{
    foreach ($xs as $fresh) {
        $total = $fresh;
    }

    $outer = 0;
    foreach ($xs as $outer) { // E
        $seen = $outer;
    }

    $key = 'k';
    foreach ($map as $key => $value) { // E
        $lastValue = $value;
    }

    $p1 = 0;
    foreach ($pairs as [$p1, $p2]) { // E
        $lastPair = $p2;
    }

    foreach ($pairs as [$q1, $q2]) {
        $pair = $q1 + $q2;
    }

    // PHP has no block scope: $item still holds the first loop's last value.
    foreach ($xs as $item) {
        $firstItem = $item;
    }
    foreach ($xs as $item) { // E
        $secondItem = $item;
    }

    return ($total ?? 0) + $outer + ($seen ?? 0) + ($lastValue ?? 0) + ($lastPair ?? 0) + ($pair ?? 0) + strlen($key) + ($firstItem ?? 0) + ($secondItem ?? 0);
}

function closures(int $param): int
{
    $captured = 1;
    $notCaptured = 1;

    $fresh = function (int $cp): int {
        $local = 1;

        return $local + $cp;
    };

    $reassignsLocal = function (): int {
        $local = 1;
        $local = 2; // E

        return $local;
    };

    $reassignsParam = function (int $cp): int {
        $cp = 3; // E

        return $cp;
    };

    $reassignsUse = function () use ($captured): int {
        $captured = 2; // E

        return $captured;
    };

    $shadowsOuter = function (): int {
        $notCaptured = 2;

        return $notCaptured;
    };

    $arrow = fn (int $ap): int => ($ap = 1) + ($param = 2); // Ex2

    return $fresh(1) + $reassignsLocal() + $reassignsParam(1) + $reassignsUse() + $shadowsOuter() + $arrow(1) + $notCaptured;
}

function suppressed(int $p, bool $cond): int
{
    $a = 1;
    // @phpstan-ignore functional.noReassignment
    $a = 2;
    $a += 1; // @phpstan-ignore functional.noReassignment

    for ($i = 0; $i < 3; $i++) { // @phpstan-ignore functional.noReassignment
        $a = $a + $i; // @phpstan-ignore functional.noReassignment
    }

    $p = 0; // @phpstan-ignore functional.noReassignment

    if ($cond) {
        $v = 1;
    }
    $v = 2; // @phpstan-ignore functional.noReassignment

    return $a + $v + $p;
}

function notAnalysed(string $name): int
{
    $a = 1;
    $b = &$a;
    $list = [3, 1, 2];
    sort($list);
    $$name = 1;
    static $calls = 0;

    return $a + $b + $list[0] + $calls;
}

function staticAndGlobal(): int
{
    static $calls = 0;
    $calls++; // E
    global $config;
    $config = 1; // E

    return $calls;
}

/** @param list<int> $xs */
function mutableParameter(#[\PhpstanFunctional\Attribute\Mutable(reason: 'Mutable permits object mutation, not rebinding')] array $xs): int
{
    $xs[] = 1; // E

    return count($xs);
}

function catchRebinding(): int
{
    $e = 1;
    try {
        mayThrow();
    } catch (\RuntimeException $e) {
        return 0;
    }

    return $e;
}

/** @param array<string, int> $vars */
function afterExtract(array $vars, bool $cond): int
{
    $known = 1;
    extract($vars);
    if ($cond) {
        $q = 1;
    }
    $q = 2;
    $known = 2; // E

    return $q + $known;
}

$fileLevel = 1;
$fileLevel = 2;
