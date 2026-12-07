<?php

declare(strict_types=1);

namespace App\Domain\NoReassignment\Overlap;

final class Order
{
    public string $status = 'new';

    /** @var list<string> */
    public array $tags = [];
}

/**
 * functional.immutableParameter owns writes through an object rooted at a parameter;
 * functional.noReassignment owns writes to the parameter variable itself.
 *
 * @param list<string> $names
 * @param \ArrayAccess<string, int> $bag
 */
function overlap(Order $order, array $names, \ArrayAccess $bag): Order
{
    $order->status = 'paid'; // E immutableParameter
    $order->tags[] = 'x'; // E immutableParameter
    $bag['k'] = 1; // E immutableParameter
    $names[] = 'y'; // E noReassignment
    $order = clone $order; // E noReassignment
    $order->status = 'copy'; // E immutableParameter (name-based, see its rule page)

    return $order;
}
