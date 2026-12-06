<?php

declare(strict_types=1);

namespace App\Domain;

use PhpstanFunctional\Attribute\Mutable;

final class HookedProperties
{
    // Backed property with a set hook: writable storage, cannot be readonly in PHP.
    public string $name {
        set(string $value) {
            $this->name = strtoupper($value);
        }
    }

    // Virtual (get-only, no backing storage): not reported.
    public string $full {
        get => $this->first . ' ' . $this->last;
    }

    #[Mutable(reason: 'Normalized on write')]
    public string $title {
        set => trim($value);
    }

    public function __construct(
        private readonly string $first,
        private readonly string $last,
        public string $promotedHooked {
            set => trim($value);
        },
    ) {}
}

final class AsymmetricVisibility
{
    public private(set) int $count = 0;
}
