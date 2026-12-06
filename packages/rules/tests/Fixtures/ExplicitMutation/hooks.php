<?php

declare(strict_types=1);

namespace App\Domain\ExplicitMutation;

use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Hooked
{
    #[Mutable(reason: 'Normalized on write')]
    public string $name = '' {
        set (string $value) {
            // Writing the backing store from its own set hook is the assignment itself.
            $this->name = strtolower($value);
        }
    }

    #[Mutable(reason: 'Change counter')]
    private int $changes = 0;

    #[Mutable(reason: 'Cache')]
    private ?int $cache = null;

    #[Mutable(reason: 'Counted writes')]
    public int $counted = 0 {
        set {
            $this->changes++; // E another property from a hook
            $this->counted = $value;
        }
    }

    public int $lazy {
        get {
            return $this->cache ??= 42; // E get hooks are not exempt
        }
    }

    #[Mutates(reason: 'Reset everything')]
    public function reset(): void
    {
        $this->changes = 0;
        $this->cache = null;
    }
}
