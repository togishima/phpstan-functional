<?php

declare(strict_types=1);

namespace App\Domain\NoMutablePropertyType;

use PhpstanFunctional\Attribute\Mutable;

final readonly class Money
{
    public function __construct(public int $amount, public Currency $currency) {}
}

enum Currency: string
{
    case Eur = 'EUR';
}

/** Final with only readonly properties: immutable by the evidence rule. */
final class Point
{
    public function __construct(public readonly int $x, public readonly int $y) {}
}

/** Cycle through itself: assumed immutable while being classified. */
final readonly class Node
{
    public function __construct(public int $value, public ?Node $next = null) {}
}

/** readonly class, but it holds a DateTime: mutable through its property. */
final readonly class Event
{
    public function __construct(public \DateTime $at) {} // E
}

final class Counter
{
    #[Mutable(reason: 'Accumulator')]
    private int $count = 0;
}

class MyDate extends \DateTime {}

final class Holder
{
    private \DateTime $plain; // E DateTime

    public function __construct(
        public readonly \DateTime $promoted, // E readonly does not make DateTime immutable
        public readonly \DateTimeImmutable $immutable,
        public readonly Money $money,
        public readonly Point $point,
        public readonly Node $node,
        public readonly Currency $currency,
        public readonly int|\DateTime $union, // E one mutable branch
        public readonly ?\DateTime $nullable, // E
        public readonly Event $event, // E via Event::$at
        public readonly Counter $counter, // E declares #[Mutable]
        public readonly MyDate $myDate, // E subclass of DateTime
        public readonly \ArrayObject $arrayObject, // E
        public readonly \SplObjectStorage $storage, // E
        public readonly \stdClass $std, // E
        public readonly \DateTimeZone $zone,
        /** @var array{at: \DateTime, n: int} */
        public readonly array $shape, // E array shape with a mutable element
        /** @var array{at: \DateTimeImmutable, n: int} */
        public readonly array $immutableShape,
        /** @var list<\DateTime> */
        public readonly array $list, // E
        /** @var array<string, list<int|string>> */
        public readonly array $nested,
        public readonly array $untypedArray,
        #[Mutable(reason: 'The clock is intentionally shared')]
        private \DateTime $exempt,
    ) {
        $this->plain = new \DateTime();
    }

    private static \DateTime $static;
}

/** Unknown outcomes are not reported by default (fail-open). */
class NotFinal
{
    public function __construct(public readonly int $x) {}
}

interface Clock {}

final class Unknowns
{
    public function __construct(
        public readonly NotFinal $notFinal,
        public readonly Clock $clock,
        public readonly \DateTimeInterface $dateInterface,
        public readonly mixed $mixed,
        public readonly object $object,
        public readonly \Closure $closure,
        /** @var list<NotFinal> */
        public readonly array $listOfUnknown,
    ) {}
}
