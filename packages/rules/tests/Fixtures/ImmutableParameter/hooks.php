<?php

declare(strict_types=1);

namespace App\Domain\ImmutableParameter\Hooks;

use PhpstanFunctional\Attribute\Mutates;

final class Item
{
    #[Mutates(reason: 'Stamp')]
    public function stamp(): void {}
}

final class Holder
{
    public Item $item {
        set(Item $value) {
            $value->stamp(); // E hook parameter
            $this->item = $value;
        }
    }
}
