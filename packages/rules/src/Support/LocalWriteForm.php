<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

enum LocalWriteForm: string
{
    /** `$x = ...`, `[$x, $y] = ...`, `$xs[] = ...`, `$xs['k'] = ...`. */
    case Assign = 'assign';
    /** `$x += ...`, `$x ??= ...`, `$xs['k'] .= ...`. */
    case Compound = 'compound';
    /** `++$x`, `$x++`. */
    case Increment = 'increment';
    /** `--$x`, `$x--`. */
    case Decrement = 'decrement';
    /** `unset($x)`, `unset($xs['k'])`. */
    case Unset = 'unset';
    /** `foreach ($xs as $k => $v)`. */
    case Foreach = 'foreach';

    /**
     * @param string $target e.g. `$items[...]`
     */
    public function describe(string $target): string
    {
        return match ($this) {
            self::Assign => 'Assignment to ' . $target,
            self::Compound => 'Compound assignment to ' . $target,
            self::Increment => 'Increment of ' . $target,
            self::Decrement => 'Decrement of ' . $target,
            self::Unset => 'unset(' . $target . ')',
            self::Foreach => 'foreach target ' . $target,
        };
    }
}
