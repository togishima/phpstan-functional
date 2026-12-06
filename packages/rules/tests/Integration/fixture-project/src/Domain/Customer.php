<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class Customer
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}

    public function withName(string $name): self
    {
        return new self($name, $this->email);
    }
}
