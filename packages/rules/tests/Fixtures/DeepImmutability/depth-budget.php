<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\DepthBudget;

/**
 * With deepImmutabilityMaxDepth: 3, Holder::$a reaches Leaf at two depths: directly at the
 * third level (within the cap) and through Middle at the fourth (past it). Leaf is reached
 * within the cap first here; depth-budget-reverse.php declares the two properties the
 * other way round. Both must report Holder::$a as Unknown.
 */
final readonly class Leaf {}

final readonly class Middle
{
    public function __construct(public Leaf $leaf) {}
}

final readonly class Branch
{
    public function __construct(public Leaf $direct, public Middle $indirect) {}
}

final readonly class Holder
{
    public function __construct(public Branch $a) {} // E depth cap
}
