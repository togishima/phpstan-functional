<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

enum ParameterMutationKind: string
{
    /** `$param->prop = ...`, `+=`, `++`, `$param->items[] = ...`, `unset($param->x)`, foreach targets. */
    case Write = 'write';
    /** `$param->increment()` where the method carries #[Mutates]. */
    case MutatesCall = 'mutatesCall';
    /** `sort($param)`: passed to a by-reference parameter. */
    case ByReference = 'byReference';
    /** `cancel($param)` where the callee's parameter carries #[Mutable]. */
    case MutableArgument = 'mutableArgument';

    public function tip(): string
    {
        return match ($this) {
            self::Write, self::MutatesCall => "Return a new value instead, or mark the parameter #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if the function intentionally modifies its argument.",
            self::ByReference => "Pass a local copy (\$copy = \$param;), or mark the parameter #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')].",
            self::MutableArgument => "The callee declares that it modifies this argument. Pass a copy, or mark this parameter #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] as well.",
        };
    }
}
