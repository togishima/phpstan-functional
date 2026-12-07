<?php

declare(strict_types=1);

namespace App\Domain\HiddenMutation\Local;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Item
{
    #[Mutable(reason: 'Quantity changes')]
    public int $qty = 0;

    #[Mutates(reason: 'Bump the quantity')]
    public function bump(): void
    {
        $this->qty++;
    }

    public function peek(): int
    {
        return $this->qty;
    }
}

final class Plain
{
    public function bump(): void {}
}

final class Cart
{
    /** @var list<Item> */
    private array $items = [];

    #[Mutable(reason: 'Cached total')]
    private int $total = 0;

    public function __construct(
        private Item $item,
        private ?Item $maybe = null,
        private Item|Plain $either = new Plain(),
    ) {
        // Constructor: initialization, not reported (same policy as explicitMutation).
        $this->item->bump();
        $this->recalc();
        $this->item->qty = 1;
    }

    public function nestedWrites(): void
    {
        $this->item->qty = 2; // E
        $this->item->qty += 1; // E
        $this->item->qty++; // E
        --$this->item->qty; // E
        $this->items[0]->qty = 3; // E
        [$this->item->qty, $this->maybe->qty] = [4, 5]; // Ex2
        unset($this->item->qty); // E
        foreach ([1, 2] as $this->item->qty) { // E
        }
    }

    #[Mutates(reason: 'Set the quantity')]
    public function nestedAllowed(): void
    {
        $this->item->qty = 5;
    }

    public function oneHop(): void
    {
        $this->item->bump(); // E
    }

    public function nullsafe(): void
    {
        $this->maybe?->bump(); // E
    }

    public function nullableWithoutNullsafe(): void
    {
        $this->maybe->bump(); // E
    }

    public function throughArray(): void
    {
        $this->items[0]->bump(); // E
    }

    public function union(): void
    {
        $this->either->bump(); // E
    }

    public function helperCall(): void
    {
        $this->recalc(); // E
    }

    // Direct write without #[Mutates]: explicitMutation's diagnostic, not ours.
    public function recalc(): void
    {
        $this->total = 0;
    }

    public function twoHop(): void
    {
        $this->middle(); // E
    }

    public function middle(): void
    {
        $this->item->bump(); // E
    }

    public function selfAndStatic(): void
    {
        self::recalc(); // E
        static::recalc(); // E
    }

    public function pure(): int
    {
        return $this->sum() + $this->item->peek();
    }

    public function sum(): int
    {
        return $this->total + $this->item->qty;
    }

    public function recursive(int $n): int
    {
        return $n <= 0 ? 0 : $this->recursive($n - 1);
    }

    public function ping(int $n): int
    {
        return $n <= 0 ? 0 : $this->pong($n - 1);
    }

    public function pong(int $n): int
    {
        return $n <= 0 ? 0 : $this->ping($n - 1);
    }

    public function mutPing(): void
    {
        $this->mutPong(); // E
    }

    public function mutPong(): void
    {
        $this->mutPing(); // E
        $this->item->bump(); // E
    }

    #[Mutates(reason: 'Bump and schedule more')]
    public function closures(): void
    {
        $this->item->bump();
        $f = function (): void {
            $this->item->bump(); // E
        };
        $g = fn (): int => $this->item->qty = 1; // E
        $f();
        $g();
    }

    // Closures do not make the enclosing method mutate: callers of deferred() stay silent.
    public function deferred(): \Closure
    {
        return function (): void {
            $this->item->bump(); // E
        };
    }

    public function callsDeferred(): void
    {
        $this->deferred();
    }

    public function dynamicAndForeign(string $m, mixed $x, Item $param, callable $fn): void
    {
        $this->{$m}();
        $this->item->{$m}();
        $x->bump();
        $param->bump();
        $local = new Item();
        $local->bump();
        $fn();
        $this->getItem()->bump();
    }

    public function getItem(): Item
    {
        return $this->item;
    }
}

class Base
{
    #[Mutable(reason: 'Counter')]
    protected int $n = 0;

    public function touch(): void
    {
        $this->n++;
    }
}

final class Derived extends Base
{
    public function viaParent(): void
    {
        parent::touch(); // E
    }

    public function inherited(): void
    {
        $this->touch(); // E
    }
}

interface Repo
{
    public function save(): void;
}

interface Store
{
    #[Mutates(reason: 'Stores the value')]
    public function put(): void;
}

final class MemRepo implements Repo
{
    #[Mutable(reason: 'Saved flag')]
    private bool $saved = false;

    #[Mutates(reason: 'Remember the save')]
    public function save(): void
    {
        $this->saved = true;
    }
}

final class UsesRepo
{
    public function __construct(
        private Repo $repo,
        private MemRepo $mem,
        private Store $store,
    ) {}

    // The interface declaration has no #[Mutates]: implementations are not guessed.
    public function viaInterface(): void
    {
        $this->repo->save();
    }

    public function viaConcrete(): void
    {
        $this->mem->save(); // E
    }

    public function viaMarkedInterface(): void
    {
        $this->store->put(); // E
    }
}

trait BumpsItem
{
    public function bumpFromTrait(): void
    {
        $this->item->bump(); // E
    }
}

final class TraitUser
{
    use BumpsItem;

    public function __construct(
        private Item $item,
    ) {}

    public function callsTrait(): void
    {
        $this->bumpFromTrait(); // E
    }
}
