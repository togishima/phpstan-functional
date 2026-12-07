<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node\Expr;

/**
 * A write whose root is a plain local variable, e.g. `$total += 1` or `$items[] = $x`
 * (functional.noReassignment). See LocalWriteFinder.
 */
final readonly class LocalWrite
{
    /**
     * @param string $variable name of the root variable, without `$`
     * @param Expr $target the written expression (`$items[]` for `$items[] = $x`)
     * @param int $position start file position of the root variable, used to join with
     *        loop data collected elsewhere
     * @param LocalWriteForm $form how the variable is written
     */
    public function __construct(
        public string $variable,
        public Expr $target,
        public int $position,
        public LocalWriteForm $form,
    ) {}
}
