<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\Cycles;

/** Direct self-cycle: assumed immutable while being classified. */
final readonly class Node
{
    public function __construct(public int $value, public ?Node $next = null) {}
}

/**
 * Regular generic recursion: Node<T> -> ?GenericNode<T> keeps the same key.
 *
 * @template T
 */
final readonly class GenericNode
{
    /**
     * @param T $value
     * @param GenericNode<T>|null $next
     */
    public function __construct(public mixed $value, public ?GenericNode $next = null) {}
}

/** Clean mutual cycle. */
final readonly class CleanA
{
    public function __construct(public ?CleanB $b = null) {}
}

final readonly class CleanB
{
    public function __construct(public ?CleanA $a = null) {}
}

/** Dirty mutual cycle, A declared (and analysed) first: A -> B(DateTime) -> A. */
final readonly class DirtyA
{
    public function __construct(public ?DirtyB $b = null) {} // E via DirtyB::$at
}

final readonly class DirtyB
{
    public function __construct(public ?DirtyA $a, public \DateTime $at) {} // E direct
}

final readonly class CycleHolder
{
    /**
     * @param GenericNode<int> $cleanNode
     * @param GenericNode<\DateTime> $dirtyNode
     */
    public function __construct(
        public Node $node,
        public GenericNode $cleanNode,
        public GenericNode $dirtyNode, // E
        public CleanA $cleanA,
        public CleanB $cleanB,
        public DirtyA $dirtyA, // E
        public DirtyB $dirtyB, // E
    ) {}
}
