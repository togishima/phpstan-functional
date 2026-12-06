<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Rules\Rule;
use PhpstanFunctional\Support\ExplicitMutationChecker;
use PhpstanFunctional\Support\WriteTargetExtractor;

/**
 * functional.explicitMutation — expression writes rooted at `$this->property`:
 * `=`, every compound assignment (`+=`, `.=`, `??=`, ...), `++`/`--` (pre and post),
 * array dims (`$this->items[] =`, `$this->a[0]['b'] =`) and destructuring
 * (`[$this->x, $this->y] = ...`).
 *
 * Reference assignment (`$this->x = &$y`) is left to functional.noReference so the
 * same node is not reported twice. See ExplicitMutationChecker for the policy.
 *
 * @implements Rule<Expr>
 */
final readonly class ExplicitMutationRule implements Rule
{
    public const string IDENTIFIER = 'functional.explicitMutation';

    public function __construct(
        private ExplicitMutationChecker $checker,
    ) {}

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        // PHPStan 2.4 dispatches a virtual Assign (with a VirtualNode right-hand side) for
        // `foreach ($xs as [...])`; 2.1.18 does not. Foreach targets are owned by
        // ExplicitMutationForeachRule, so skip virtual assignments to report them once.
        if ($node instanceof Expr\Assign && $node->expr instanceof VirtualNode) {
            return [];
        }

        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignOp) {
            return $this->checker->check(WriteTargetExtractor::targets($node->var, $scope), $scope);
        }

        if ($node instanceof Expr\PreInc || $node instanceof Expr\PostInc
            || $node instanceof Expr\PreDec || $node instanceof Expr\PostDec
        ) {
            return $this->checker->check(WriteTargetExtractor::targets($node->var, $scope), $scope);
        }

        return [];
    }
}
