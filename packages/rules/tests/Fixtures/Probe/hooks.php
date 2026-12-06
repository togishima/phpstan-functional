<?php

declare(strict_types=1);

namespace Probe;

final class Hooked
{
    public string $name {
        set(string $value) {
            $this->name = strtoupper($value);
        }
    }

    public string $full {
        get => $this->first . ' ' . $this->last;
    }

    private string $first = '';
    private string $last = '';

    public private(set) int $asymmetric = 0;

    public function __construct(
        public string $promotedHooked {
            set => trim($value);
        },
    ) {}
}
