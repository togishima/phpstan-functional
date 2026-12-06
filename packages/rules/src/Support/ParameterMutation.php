<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node;

/**
 * One operation that modifies the value rooted at a variable (functional.immutableParameter).
 * Whether the variable is a parameter is decided by the caller.
 */
final readonly class ParameterMutation
{
    /**
     * @param string $variable root variable name without `$`
     * @param string $what e.g. "Write to $order->status"
     */
    public function __construct(
        public string $variable,
        public ParameterMutationKind $kind,
        public string $what,
        public Node $node,
    ) {}
}
