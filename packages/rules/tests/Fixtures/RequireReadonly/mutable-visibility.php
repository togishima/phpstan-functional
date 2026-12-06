<?php

declare(strict_types=1);

namespace App\Domain\MutableVisibility;

use PhpstanFunctional\Attribute\Mutable;

class Account
{
    #[Mutable(reason: 'Private storage is the recommended shape')]
    private int $privateBalance = 0;

    #[Mutable(reason: 'Public mutable storage')]
    public int $publicBalance = 0; // E

    #[Mutable(reason: 'Writable by subclasses')]
    protected int $protectedBalance = 0; // E

    #[Mutable(reason: 'Readable from outside, writable only here')]
    public private(set) int $asymmetric = 0; // E read visibility decides

    public function __construct(
        #[Mutable(reason: 'Promoted and public')] // E reported at the promoted parameter's first line
        public int $promotedPublic = 0,
        #[Mutable(reason: 'Promoted and private')]
        private int $promotedPrivate = 0,
    ) {}

    public int $plain = 0; // E (the regular requireReadonly message)

    public readonly int $readonly;
}
