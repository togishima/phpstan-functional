<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * P3 Probe 1 (test-only, not shipped): checks what @api Scope methods report at
 * local-variable write nodes across straight-line code, branches, try/catch, loops,
 * parameters, closures, and arrow functions.
 *
 * @implements Rule<Node>
 */
final class ReassignmentScopeProbeRule implements Rule
{
    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        /** @var list<array{string, string}> $entries list of [kind, varName] */
        $entries = [];

        if ($node instanceof Expr\Assign) {
            if ($node->expr instanceof VirtualNode) {
                return [];
            }
            $entries = $this->extractAssignTargets($node->var);
        } elseif ($node instanceof Expr\AssignOp) {
            $kind = str_replace('PhpParser\\Node\\Expr\\', '', $node::class);
            $entries = $this->extractSingleTarget($node->var, $kind);
        } elseif (
            $node instanceof Expr\PreInc
            || $node instanceof Expr\PostInc
            || $node instanceof Expr\PreDec
            || $node instanceof Expr\PostDec
        ) {
            $kind = str_replace('PhpParser\\Node\\Expr\\', '', $node::class);
            $entries = $this->extractSingleTarget($node->var, $kind);
        } elseif ($node instanceof Stmt\Unset_) {
            foreach ($node->vars as $var) {
                $entries = [...$entries, ...$this->extractSingleTarget($var, 'Unset_')];
            }
        } elseif ($node instanceof Stmt\Foreach_) {
            if ($node->keyVar !== null) {
                $entries = [...$entries, ...$this->extractForeachTargets($node->keyVar, 'ForeachKey')];
            }
            $entries = [...$entries, ...$this->extractForeachTargets($node->valueVar, 'ForeachVal')];
        }

        if ($entries === []) {
            return [];
        }

        $errors = [];
        $first = $scope->isInFirstLevelStatement() ? 'yes' : 'no';
        $closure = $scope->isInAnonymousFunction() ? 'yes' : 'no';
        $fn = $scope->getFunctionName() ?? '-';

        foreach ($entries as [$kind, $name]) {
            $has = $scope->hasVariableType($name);
            $hasStr = $has->yes() ? 'yes' : ($has->maybe() ? 'maybe' : 'no');
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s var=$%s has=%s firstLevel=%s closure=%s in=%s',
                $kind,
                $name,
                $hasStr,
                $first,
                $closure,
                $fn,
            ))->identifier('probe.reassignment')->build();
        }

        return $errors;
    }

    /**
     * @return list<array{string, string}>
     */
    private function extractAssignTargets(Expr $var): array
    {
        if ($var instanceof Expr\List_ || $var instanceof Expr\Array_) {
            $targets = [];
            foreach ($var->items as $item) {
                if ($item !== null) {
                    $targets = [...$targets, ...$this->extractAssignTargets($item->value)];
                }
            }

            return $targets;
        }

        return $this->extractSingleTarget($var, 'Assign');
    }

    /**
     * @return list<array{string, string}>
     */
    private function extractForeachTargets(Expr $var, string $kind): array
    {
        if ($var instanceof Expr\List_ || $var instanceof Expr\Array_) {
            $targets = [];
            foreach ($var->items as $item) {
                if ($item !== null) {
                    $targets = [...$targets, ...$this->extractForeachTargets($item->value, $kind)];
                }
            }

            return $targets;
        }

        return $this->extractSingleTarget($var, $kind);
    }

    /**
     * @return list<array{string, string}>
     */
    private function extractSingleTarget(Expr $expr, string $baseKind): array
    {
        $hasDim = false;
        while ($expr instanceof Expr\ArrayDimFetch) {
            $hasDim = true;
            $expr = $expr->var;
        }

        if (!$expr instanceof Expr\Variable || !is_string($expr->name) || $expr->name === 'this') {
            return [];
        }

        $kind = $hasDim && $baseKind === 'Assign' ? 'Assign(dim)' : $baseKind;

        return [[$kind, $expr->name]];
    }
}
