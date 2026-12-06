<?php

declare(strict_types=1);

namespace App\Domain\ImmutableParameter;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

interface Cancellable
{
    #[Mutates(reason: 'Cancels the order')]
    public function cancel(): void;
}

final class Order implements Cancellable
{
    #[Mutable(reason: 'Lifecycle')]
    public string $status = 'open';

    /** @var list<string> */
    #[Mutable(reason: 'Tags')]
    public array $tags = [];

    #[Mutable(reason: 'Parent link')]
    public ?Order $parent = null;

    #[Mutates(reason: 'Record a touch')]
    public function touch(): void {}

    /** #[Mutates] is declared on the interface. */
    public function cancel(): void {}

    public function total(): int
    {
        return 0;
    }
}

final class Other
{
    public function touch(): void {}
}

/**
 * @param array<string, int> $items
 * @param \ArrayObject<string, int> $bag
 */
function writes(Order $order, array $items, \ArrayObject $bag, int $n): void
{
    $order->status = 'x'; // E
    $order->status .= 'x'; // E
    $order->tags[] = 'x'; // E
    $order->parent->status = 'x'; // E
    [$order->status, $local] = ['x', 1]; // E
    unset($order->tags[0]); // E
    $bag['k'] = 1; // E ArrayAccess object
    foreach ($items as $order->status) {} // E
    $items[] = 1;
    $items['k'] = 2;
    unset($items['k']);
    $n++;
    $order = new Order();
}

function calls(Order $order, Cancellable $cancellable, ?Order $maybe, Order|Other $union, Other $other): void
{
    $order->touch(); // E
    $order->cancel(); // E #[Mutates] on the interface method
    $cancellable->cancel(); // E
    $maybe?->touch(); // E
    $union->touch(); // E one branch is #[Mutates]
    $order->parent?->touch(); // E
    $order->total();
    $other->touch();
    $name = 'touch';
    $order->$name();
}

/**
 * @param list<int> $items
 * @param list<int> $more
 */
function byReference(array $items, Order $order, string $subject, array $more): void
{
    sort($items); // E
    array_push($order->tags, 'x'); // E
    preg_match('/x/', $subject, $more); // E
    sort(array: $items); // E
    $copy = $items;
    sort($copy);
    usort($copy, static fn (int $a, int $b): int => $a <=> $b);
}

function cancelOrder(#[Mutable(reason: 'Command explicitly updates its argument')] Order $order): void
{
    $order->touch();
    $order->status = 'x';
    sort($order->tags);
}

function passesReadOnly(Order $order): void
{
    cancelOrder($order); // E
    cancelOrder(order: $order); // E
    cancelOrder($order->parent ?? new Order());
}

function passesMutable(#[Mutable(reason: 'Forwarded to cancelOrder')] Order $order): void
{
    cancelOrder($order);
}

final class Command
{
    public function __construct(#[Mutable(reason: 'Executes against the order')] Order $order)
    {
        $order->touch();
    }
}

final class Service
{
    public function __construct(
        #[Mutable(reason: 'Shared aggregate, promoted')]
        private Order $order,
        Order $other,
    ) {
        $order->touch();
        $other->touch(); // E
    }

    public function handle(Order $order, #[Mutable(reason: 'Target of the operation')] Order $target): void
    {
        $order->touch(); // E
        $target->touch();
        $this->order->touch();
        self::helper($order); // E static method
        new Command($order); // E constructor
        $this->mutate($order); // E method
        $this->mutate($target);
    }

    private function mutate(#[Mutable(reason: 'Mutates the order')] Order $order): void
    {
        $order->touch();
    }

    private static function helper(#[Mutable(reason: 'Mutates the order')] Order $order): void
    {
        $order->touch();
    }
}

/**
 * @param list<Order> $orders
 */
function closures(Order $order, #[Mutable(reason: 'Mutable in the function itself')] Order $mutable, array $orders): void
{
    $order->status;
    $a = function (Order $o): void {
        $o->touch(); // E closure parameter
    };
    $b = function (#[Mutable(reason: 'The callback updates each order')] Order $o): void {
        $o->touch();
    };
    $c = fn (Order $o) => $o->touch(); // E arrow function parameter
    $d = function () use ($order): void {
        $order->touch(); // E captured parameter
    };
    $e = fn () => $mutable->touch(); // E closures do not inherit #[Mutable]
    $f = function (): void {
        $order = new Order();
        $order->touch();
    };
    $g = function (Order $order): void {
        $order->touch(); // E shadowing closure parameter
    };
    $h = function () use ($order): void {
        $inner = fn () => $order->status = 'x'; // E captured through two closures
    };
    array_map(static fn (Order $o) => $o->touch(), $orders); // E
    $i = static fn (#[Mutable(reason: 'Mutable arrow parameter')] Order $o) => $o->touch();
    $mutable->touch();
}
