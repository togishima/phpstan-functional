<?php

declare(strict_types=1);

namespace App\Domain;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutable as Writable;

final class PlainProperty
{
    private int $count = 0;
}

final class PromotedProperty
{
    public function __construct(
        private string $name,
        private readonly string $email,
    ) {}
}

final class ReadonlyProperty
{
    public readonly int $value;

    public function __construct(int $value)
    {
        $this->value = $value;
    }
}

final readonly class ReadonlyClass
{
    public function __construct(
        public string $name,
    ) {}

    private int $count;
}

final class MutableWithReason
{
    #[Mutable(reason: 'Counter is an intentionally stateful accumulator')]
    private int $count = 0;

    public function __construct(
        #[Mutable(reason: 'Promoted and intentionally writable')]
        private int $promoted,
    ) {}
}

final class MutableViaAliasAndFqcn
{
    #[Writable(reason: 'Alias import resolves to the same attribute')]
    private int $a = 0;

    #[\PhpstanFunctional\Attribute\Mutable(reason: 'Fully qualified')]
    private int $b = 0;
}

final class ForeignMutableAttribute
{
    #[\Other\Mutable(reason: 'Same short name, different attribute')]
    private int $count = 0;
}

final class PhpDocReadonly
{
    /** @readonly */
    private int $value;

    /**
     * @readonly
     * @phpstan-allow-private-mutation
     */
    private int $privatelyMutable;

    public function __construct(
        /** @readonly */
        private int $promotedDoc,
    ) {
        $this->value = 1;
        $this->privatelyMutable = 1;
    }
}

/** @immutable */
final class PhpDocImmutableClass
{
    private int $value = 0;

    public function __construct(
        private int $promoted,
    ) {}
}

final class StaticIsOutOfThisRule
{
    private static int $instances = 0;
}

final class MultipleInOneStatement
{
    private int $a = 0, $b = 0;
}

function anonymous(): object
{
    return new class {
        private int $x = 0;
    };
}
