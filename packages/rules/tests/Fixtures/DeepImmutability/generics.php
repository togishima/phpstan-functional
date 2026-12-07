<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\Generics;

use PhpstanFunctional\Attribute\Mutable;

/**
 * Generic container: its own template type is parametric (checked at every
 * specialization), so the declaration itself is not reported.
 *
 * @template T
 */
final readonly class Box
{
    /** @param T $value */
    public function __construct(public mixed $value) {}
}

/**
 * @template U
 */
final readonly class Outer
{
    /** @param U $inner */
    public function __construct(public mixed $inner) {}
}

/**
 * A template bounded by a known mutable type is mutable in every specialization.
 *
 * @template T of \DateTime
 */
final readonly class DateBox
{
    /** @param T $value */
    public function __construct(public \DateTime $value) {} // E
}

final readonly class Holder
{
    /**
     * @param Box<\DateTime> $mutableBox
     * @param Box<\DateTimeImmutable> $immutableBox
     * @param Box<list<\DateTime>> $listBox
     * @param Outer<Box<\DateTime>> $nestedMutable
     * @param Outer<Box<\DateTimeImmutable>> $nestedImmutable
     * @param list<Box<\DateTime>> $boxes
     * @param Box<int>|Box<\DateTime> $unionBox
     */
    public function __construct(
        public Box $mutableBox, // E Box<DateTime>
        public Box $immutableBox,
        public Box $listBox, // E Box<list<DateTime>>
        public Outer $nestedMutable, // E Outer<Box<DateTime>>
        public Outer $nestedImmutable,
        public array $boxes, // E list<Box<DateTime>>
        public Box $unionBox, // E one branch
    ) {}
}

/** Three-level graph Order -> Line -> Product -> DateTime: every claim on the path is broken. */
final readonly class Product
{
    public function __construct(public string $sku, public \DateTime $releasedAt) {} // E
}

final readonly class Line
{
    public function __construct(public Product $product, public int $quantity) {} // E
}

final readonly class Order
{
    /** @param list<Line> $lines */
    public function __construct(public array $lines) {} // E
}

/** Three-level graph ending in a #[Mutable] property. */
final class Tally
{
    #[Mutable(reason: 'Running count')]
    public int $count = 0;
}

final readonly class Report
{
    public function __construct(public Tally $tally) {} // E
}

final readonly class Summary
{
    public function __construct(public Report $report) {} // E
}

/** Final class with only readonly properties also claims immutability. */
final class Stamp
{
    /** @param Box<\DateTime> $box */
    public function __construct(public readonly Box $box) {} // E
}

/** Not a claim: final but has a non-readonly property (functional.requireReadonly territory). */
final class Draft
{
    /** @var Box<\DateTime> */
    public Box $box;
}

/** Not a claim: neither readonly nor final. */
class Plain
{
    /** @param Box<\DateTime> $box */
    public function __construct(public readonly Box $box) {}
}

final readonly class Exempt
{
    /** @param Box<\DateTime> $box */
    public function __construct(
        #[Mutable(reason: 'Scheduling cursor')]
        public Box $box,
    ) {}
}

/** Static properties are functional.mutableStaticState territory and do not break the claim. */
final class WithStatic
{
    public static ?\DateTime $cache = null;

    public function __construct(public readonly int $id) {}
}
