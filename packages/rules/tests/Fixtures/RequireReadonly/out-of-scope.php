<?php

declare(strict_types=1);

namespace App\DomainExtra;

// Must not match includeNamespaces 'App\Domain' (namespace boundary).
final class NotInScope
{
    private int $count = 0;

    public function __construct(
        private string $name,
    ) {}
}

namespace App\Domain\Legacy;

// Matches include 'App\Domain' but is listed in excludeNamespaces.
final class Excluded
{
    private int $count = 0;
}

namespace App;

final class Outside
{
    private int $count = 0;
}
