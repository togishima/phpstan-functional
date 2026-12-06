<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node\Expr;

/**
 * An expression rooted at a plain variable, e.g. `$order->lines[0]->qty` rooted at `$order`.
 */
final readonly class VariablePath
{
    /**
     * @param string $variable name of the root variable, without `$`
     * @param Expr $expr the whole expression, used for line numbers
     * @param bool $throughObject true when the path writes into an object: it contains a
     *        property fetch, or a dimension of an expression whose type is an object
     *        (ArrayAccess). False for the bare variable and for array dimensions, which
     *        only change the function's own copy of an array.
     * @param string $description e.g. `$order->lines[...]->qty`
     */
    public function __construct(
        public string $variable,
        public Expr $expr,
        public bool $throughObject,
        public string $description,
    ) {}
}
