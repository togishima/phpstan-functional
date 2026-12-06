<?php

declare(strict_types=1);

namespace Probe\DeepImmutability;

/**
 * @template T
 */
final readonly class Box
{
    /**
     * @param T $value
     */
    public function __construct(
        public mixed $value,
    ) {}
}

/**
 * @template T
 */
final readonly class DeclaredBox
{
    /** @var T */
    public mixed $value;

    /**
     * @param T $value
     */
    public function __construct(mixed $value)
    {
        $this->value = $value;
    }
}

/**
 * @template T
 */
final readonly class PrivateBox
{
    /**
     * @param T $value
     */
    public function __construct(
        private mixed $value,
    ) {}

    /** @return T */
    public function value(): mixed
    {
        return $this->value;
    }
}

/**
 * @template U
 */
final readonly class Outer
{
    /**
     * @param U $inner
     */
    public function __construct(
        public mixed $inner,
    ) {}
}

/**
 * @template T
 */
final readonly class Node
{
    /**
     * @param T $value
     * @param ?Node<T> $next
     */
    public function __construct(
        public mixed $value,
        public ?Node $next = null,
    ) {}
}

/**
 * @template T
 */
final readonly class Wrap
{
    /**
     * @param T $value
     * @param ?Wrap<list<T>> $next
     */
    public function __construct(
        public mixed $value,
        public ?Wrap $next = null,
    ) {}
}

final readonly class CleanA
{
    public function __construct(
        public ?CleanB $b = null,
    ) {}
}

final readonly class CleanB
{
    public function __construct(
        public ?CleanA $a = null,
    ) {}
}

final readonly class DirtyA
{
    public function __construct(
        public ?DirtyB $b = null,
    ) {}
}

final readonly class DirtyB
{
    public function __construct(
        public \DateTime $at,
        public ?DirtyA $a = null,
    ) {}
}

interface InterA
{
    public function a(): int;
}

interface InterB
{
    public function b(): int;
}

namespace Probe\DeepImmutability\Holders;

use Probe\DeepImmutability\Box;
use Probe\DeepImmutability\CleanA;
use Probe\DeepImmutability\DeclaredBox;
use Probe\DeepImmutability\DirtyA;
use Probe\DeepImmutability\DirtyB;
use Probe\DeepImmutability\InterA;
use Probe\DeepImmutability\InterB;
use Probe\DeepImmutability\Node;
use Probe\DeepImmutability\Outer;
use Probe\DeepImmutability\PrivateBox;
use Probe\DeepImmutability\Wrap;

final readonly class Holder
{
    /** @var Box<\DateTime> */
    public Box $boxMutable;

    /** @var Box<\DateTimeImmutable> */
    public Box $boxImmutable;

    /** @var Box<list<\DateTime>> */
    public Box $boxListMutable;

    /** @var DeclaredBox<\DateTime> */
    public DeclaredBox $declaredBoxMutable;

    /** @var PrivateBox<\DateTime> */
    public PrivateBox $privateBoxMutable;

    /** @var Outer<Box<\DateTime>> */
    public Outer $nestedMutable;

    /** @var Outer<Box<\DateTimeImmutable>> */
    public Outer $nestedImmutable;

    /** @var Node<int> */
    public Node $recursiveClean;

    /** @var Node<\DateTime> */
    public Node $recursiveDirty;

    /** @var Wrap<int> */
    public Wrap $nonRegularClean;

    /** @var Wrap<\DateTime> */
    public Wrap $nonRegularDirty;

    public CleanA $cleanCycleA;

    public DirtyA $dirtyCycleFromA;

    public DirtyB $dirtyCycleFromB;

    /** @var InterA&InterB */
    public object $intersection;

    public \Closure $closureProp;

    /** @var callable(int): int */
    public mixed $callableProp;

    /**
     * @param Box<\DateTime> $boxMutable
     * @param Box<\DateTimeImmutable> $boxImmutable
     * @param Box<list<\DateTime>> $boxListMutable
     * @param DeclaredBox<\DateTime> $declaredBoxMutable
     * @param PrivateBox<\DateTime> $privateBoxMutable
     * @param Outer<Box<\DateTime>> $nestedMutable
     * @param Outer<Box<\DateTimeImmutable>> $nestedImmutable
     * @param Node<int> $recursiveClean
     * @param Node<\DateTime> $recursiveDirty
     * @param Wrap<int> $nonRegularClean
     * @param Wrap<\DateTime> $nonRegularDirty
     * @param InterA&InterB $intersection
     * @param callable(int): int $callableProp
     */
    public function __construct(
        Box $boxMutable,
        Box $boxImmutable,
        Box $boxListMutable,
        DeclaredBox $declaredBoxMutable,
        PrivateBox $privateBoxMutable,
        Outer $nestedMutable,
        Outer $nestedImmutable,
        Node $recursiveClean,
        Node $recursiveDirty,
        Wrap $nonRegularClean,
        Wrap $nonRegularDirty,
        CleanA $cleanCycleA,
        DirtyA $dirtyCycleFromA,
        DirtyB $dirtyCycleFromB,
        object $intersection,
        \Closure $closureProp,
        callable $callableProp,
    ) {
        $this->boxMutable = $boxMutable;
        $this->boxImmutable = $boxImmutable;
        $this->boxListMutable = $boxListMutable;
        $this->declaredBoxMutable = $declaredBoxMutable;
        $this->privateBoxMutable = $privateBoxMutable;
        $this->nestedMutable = $nestedMutable;
        $this->nestedImmutable = $nestedImmutable;
        $this->recursiveClean = $recursiveClean;
        $this->recursiveDirty = $recursiveDirty;
        $this->nonRegularClean = $nonRegularClean;
        $this->nonRegularDirty = $nonRegularDirty;
        $this->cleanCycleA = $cleanCycleA;
        $this->dirtyCycleFromA = $dirtyCycleFromA;
        $this->dirtyCycleFromB = $dirtyCycleFromB;
        $this->intersection = $intersection;
        $this->closureProp = $closureProp;
        $this->callableProp = $callableProp;
    }
}
