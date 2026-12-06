<?php

declare(strict_types=1);

namespace App\Domain\MutableStaticState;

use PhpstanFunctional\Attribute\Mutable;

final class Registry
{
    public const array DEFAULTS = ['a' => 1];

    public static int $public = 0; // E

    protected static int $protected = 0; // E

    private static ?self $instance = null; // E

    #[Mutable(reason: 'Does not exempt static state')]
    private static int $mutable = 0; // E

    private static int $a = 0, $b = 0; // Ex2

    private int $instanceProperty = 0;

    public static function instance(): self
    {
        static $local = null; // out of scope (function-local static)

        return self::$instance ??= new self();
    }
}

abstract class AbstractBase
{
    protected static array $cache = []; // E
}

trait SharedCounter
{
    private static int $count = 0; // Ex2 once per using class
}

final class FirstCounter
{
    use SharedCounter;
}

final class SecondCounter
{
    use SharedCounter;
}

function make(): object
{
    return new class {
        public static int $anonymous = 0; // E
    };
}
