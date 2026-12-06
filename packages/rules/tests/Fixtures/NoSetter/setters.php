<?php

declare(strict_types=1);

namespace App\Domain\NoSetter;

use PhpstanFunctional\Attribute\Mutates;

interface NameAware
{
    public function setName(string $name): void; // E interface methods are public API
}

abstract class Model
{
    abstract protected function setOwner(string $owner): void; // E

    private function setInternal(): void {}
}

final class Customer
{
    public function setName(string $name): void {} // E

    public function SetEmail(string $email): void {} // E PHP method names are case-insensitive

    public function SETAddress(string $address): void {} // E

    protected function setAge(int $age): void {} // E

    public static function setDefault(self $default): void {} // E

    #[Mutates(reason: 'Does not exempt a setter')] // E reported at the attribute line (method node start)
    public function setStatus(string $status): void {}

    public function __set(string $name, mixed $value): void {} // E magic

    private function setCache(): void {}

    public function setup(): void {}

    public function settings(): void {}

    public function set(string $key): void {}

    public function set_name(string $name): void {}

    public function reset(): void {}

    public function withName(string $name): self
    {
        return $this;
    }

    public function changeName(string $name): void {}
}

final class PrivateMagic
{
    private function __SET(string $name, mixed $value): void {} // E magic, whatever the visibility or case
}

trait SetsLabel
{
    public function setLabel(string $label): void {} // Ex2 once per using class
}

final class FirstLabelled
{
    use SetsLabel;
}

final class SecondLabelled
{
    use SetsLabel;
}
