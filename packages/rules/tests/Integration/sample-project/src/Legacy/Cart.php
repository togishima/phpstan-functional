<?php

declare(strict_types=1);

namespace Shop\Legacy;

use PhpstanFunctional\Attribute\Mutable;

class Cart
{
    /** @var array<string, int> */
    private static array $cache = [];

    /** @var list<string> */
    public array $items = [];

    #[Mutable]
    private int $count = 0;

    /**
     * @param list<string> $items
     */
    public function setItems(array $items): void
    {
        $this->items = $items;
    }

    public function add(string $item): void
    {
        $this->items[] = $item;
        $this->count++;
    }

    public function count(): int
    {
        return $this->count;
    }

    /**
     * @param list<int> $prices
     */
    public static function applyDiscount(array &$prices): void
    {
        foreach ($prices as &$price) {
            $price = (int) ($price * 0.9);
        }
        self::$cache['discount'] = 1;
    }

    public static function cached(string $key): ?int
    {
        return self::$cache[$key] ?? null;
    }
}
