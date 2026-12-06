<?php

declare(strict_types=1);

namespace Probe;

final class Child
{
    public int $prop = 0;
}

final class Writes
{
    private int $count = 0;
    /** @var array<mixed> */
    private array $items = [];
    private ?int $maybe = null;
    private int $x = 0;
    private int $y = 0;
    private Child $child;

    public function __construct()
    {
        $this->child = new Child();
    }

    /** @param array{int, int} $values */
    public function all(array $values, string $name): void
    {
        $this->count = 1;
        $this->count += 1;
        ++$this->count;
        $this->count--;
        $this->items[] = 1;
        $this->items['a']['b'] = 2;
        unset($this->items[0]);
        [$this->x, $this->y] = $values;
        $this->maybe ??= 0;
        $this->{$name} = 1;
        $this->child->prop = 1;
        $ref = &$this->count;
        $local = 1;
    }

    public function closures(): void
    {
        $fn = function (): void {
            $this->count = 2;
        };
        $arrow = fn (): int => $this->count++;
    }

    #[\PhpstanFunctional\Attribute\Mutates(reason: 'probe')]
    public function annotated(): void
    {
        $this->count = 3;
        $fn = function (): void {
            $this->count = 4;
        };
        $arrow = fn (): int => $this->count++;
    }
}
