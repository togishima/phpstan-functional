<?php

declare(strict_types=1);

namespace App\Domain\ExplicitMutation;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;
use PhpstanFunctional\Attribute\Mutates as Changes;

final class Child
{
    public int $value = 0;

    public function change(): void {}
}

final class Counter
{
    #[Mutable(reason: 'Counter is an intentionally stateful accumulator')]
    private int $count = 0;

    /** @var array<int|string, mixed> */
    #[Mutable(reason: 'Event log')]
    private array $items = [];

    #[Mutable(reason: 'Lazily computed')]
    private ?int $maybe = null;

    #[Mutable(reason: 'Text buffer')]
    private string $text = '';

    #[Mutable(reason: 'Swap target')]
    private int $x = 0;

    #[Mutable(reason: 'Swap target')]
    private int $y = 0;

    private int $plain = 0;

    private static int $shared = 0;

    public function __construct(
        private readonly Child $child,
        private readonly int $ro = 0,
    ) {
        // Direct initialization in the constructor is allowed, whatever the form.
        $this->count = 1;
        $this->items[] = 1;
        $this->plain = 2;
        [$this->x, $this->y] = [1, 2];
        $init = function (): void {
            $this->count = 5; // E closure in constructor
        };
    }

    public function allForms(int $value): void
    {
        $this->count = $value; // E
        $this->count += 1; // E
        $this->count -= 1; // E
        $this->count *= 2; // E
        $this->count **= 2; // E
        $this->count %= 2; // E
        $this->count <<= 1; // E
        $this->count |= 1; // E
        $this->text .= 'a'; // E
        $this->maybe ??= 0; // E
        ++$this->count; // E
        $this->count++; // E
        --$this->count; // E
        $this->count--; // E
        $this->items[] = 1; // E
        $this->items[0] = 1; // E
        $this->items['a']['b'][] = 1; // E
        $this->items[$this->count++] = 1; // Ex2
        unset($this->items[0]); // E
        unset($this->maybe); // E
        unset($this->items['a']['b'], $this->text); // Ex2
        [$this->x, $this->y] = [$this->y, $this->x]; // Ex2
        ['a' => $this->x, 'b' => [$this->y]] = ['a' => 1, 'b' => [2]]; // Ex2
        list($this->x, , $this->y) = [1, 2, 3]; // Ex2
        foreach ([1, 2] as $this->x) { // E
        }
        foreach ([1, 2] as $this->y => [$this->x]) { // Ex2
        }
    }

    #[Mutates(reason: 'Record one event')]
    public function increment(string $unknownName): void
    {
        ++$this->count;
        $this->items[] = $this->count;
        $this->items['a']['b'] = 1;
        unset($this->items[0]);
        [$this->x, $this->y] = [$this->y, $this->x];
        $this->maybe ??= 0;
        $this->{'count'} = 2;
        foreach ([1, 2] as $this->x) {
        }

        $this->plain = 1; // E property lacks #[Mutable]
        $this->undeclared = 1; // E property lacks #[Mutable]
        $knownName = 'count';
        $this->{$knownName} = 1; // resolves to the constant string 'count'
        $this->{$unknownName} = 1; // E dynamic, unknown target
        $closure = function (): void {
            $this->count++; // E closure does not inherit
        };
        $arrow = fn (): int => $this->count = 3; // E arrow function does not inherit
    }

    #[Changes(reason: 'Alias import resolves to the same attribute')]
    public function aliased(): void
    {
        $this->count = 0;
    }

    #[\PhpstanFunctional\Attribute\Mutates(reason: 'Fully qualified name')]
    public function fullyQualified(): void
    {
        $this->count = 0;
    }

    #[Mutates(reason: '  ')]
    public function blankReason(): void
    {
        $this->count = 0; // E invalid #[Mutates]
    }

    #[Mutates]
    public function missingReason(): void
    {
        $this->count = 0; // E invalid #[Mutates]
    }

    #[\Other\Mutates(reason: 'Foreign attribute with the same short name')]
    public function foreignAttribute(): void
    {
        $this->count = 0; // E
    }

    public function notAnalysed(): void
    {
        // Out of scope for the MVP (documented): child objects, aliases, locals, statics.
        $this->child->value = 1;
        $this->child->change();
        $alias = $this;
        $alias->count = 1;
        $local = [];
        $local[] = 1;
        self::$shared = 1;
        static::$shared++;
        // By-reference calls on a property are not seen as writes (noReference covers declarations only).
        sort($this->items);
        // Reference assignment to a property belongs to functional.noReference, not here.
        $source = [];
        $this->items = &$source;
    }

    public function readonlyIsLeftToCore(): void
    {
        // Native readonly legality is PHP's / PHPStan core's job (property.readOnlyAssignNotInConstructor).
        $this->ro = 5;
    }

    public function __clone()
    {
        $this->count = 0; // E no blanket exemption for __clone
    }

    public static function create(): self
    {
        return new self(new Child());
    }

    public function anonymous(): object
    {
        return new class {
            private int $z = 0;

            public function touch(): void
            {
                $this->z = 1; // E
            }
        };
    }
}

class Base
{
    #[Mutable(reason: 'Inherited counter')]
    protected int $inherited = 0;
}

final class Derived extends Base
{
    #[Mutates(reason: 'Writes an inherited #[Mutable] property')]
    public function bump(): void
    {
        $this->inherited++;
    }

    public function bumpWithoutMutates(): void
    {
        $this->inherited++; // E
    }
}

final readonly class ReadonlyEntity
{
    public function __construct(
        public int $value,
    ) {}

    public function __clone()
    {
        // Readonly re-initialization in __clone (PHP 8.3+) is core's business.
        $this->value = 1;
    }
}
