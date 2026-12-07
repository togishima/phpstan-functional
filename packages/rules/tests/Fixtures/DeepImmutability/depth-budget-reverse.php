<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\DepthBudgetReverse;

/** depth-budget.php with Branch's properties reversed: Leaf is reached past the cap first. */
final readonly class Leaf {}

final readonly class Middle
{
    public function __construct(public Leaf $leaf) {}
}

final readonly class Branch
{
    public function __construct(public Middle $indirect, public Leaf $direct) {}
}

final readonly class Holder
{
    public function __construct(public Branch $a) {} // E depth cap
}
