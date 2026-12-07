<?php

declare(strict_types=1);

namespace App\Domain\DeepImmutability\Unknowns;

interface Clock
{
    public function now(): \DateTimeImmutable;
}

final readonly class Unknowns
{
    public function __construct(
        public Clock $clock, // E interface
        public \Closure $closure, // E built-in class
        public mixed $mixed, // E
        public object $object, // E
        /** @var callable(int): int */
        public mixed $callable, // E
    ) {}
}

/** Unknown deep in the graph is reported with its path. */
final readonly class Inner
{
    public function __construct(public Clock $clock) {} // E
}

final readonly class Middle
{
    public function __construct(public Inner $inner) {} // E
}
