<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;

/**
 * Normalizes the left-hand side of a write to the roots it writes.
 *
 * targets() — `$this->property` roots (functional.explicitMutation):
 *
 * - Array dimensions are unwrapped: `$this->items[0]['a'][] = 1` writes `$this->items`.
 * - Destructuring (`[...]` / `list(...)`, nested and keyed) yields one target per element.
 * - Writes whose root is not a property fetched directly on `$this` are not targets:
 *   `$this->child->prop`, `$this->items[0]->prop`, `$local[] = 1`, `self::$x`.
 * - `$this->{expr}` resolves to a name when `expr` is a single constant string,
 *   otherwise the target is unknown (propertyName = null).
 *
 * rootVariable() — the same normalization generalized to any variable root
 * (functional.immutableParameter): `$order->lines[0]->qty`, `$order->tags[]`,
 * `$collection['k']` all root at a variable. See VariablePath.
 */
final class WriteTargetExtractor
{
    /**
     * @return list<WriteTarget>
     */
    public static function targets(Expr $var, Scope $scope): array
    {
        $targets = [];
        foreach (self::leaves($var) as $leaf) {
            $target = self::rootThisProperty($leaf, $scope);
            if ($target !== null) {
                $targets[] = $target;
            }
        }

        return $targets;
    }

    /**
     * The written expressions of an assignment target: destructuring (`[...]` /
     * `list(...)`, nested and keyed) yields one leaf per element.
     *
     * @return list<Expr>
     */
    public static function leaves(Expr $var): array
    {
        if (!$var instanceof Expr\List_ && !$var instanceof Expr\Array_) {
            return [$var];
        }

        $leaves = [];
        foreach ($var->items as $item) {
            if ($item !== null) {
                $leaves = [...$leaves, ...self::leaves($item->value)];
            }
        }

        return $leaves;
    }

    /**
     * Unwraps array dimensions and (nullsafe) property fetches down to a plain variable
     * other than `$this`. Returns null for any other root (method/function call results,
     * static properties, dynamic variable names `$$x`, `$this`).
     */
    public static function rootVariable(Expr $expr, Scope $scope): ?VariablePath
    {
        $throughObject = false;
        $suffix = '';
        $current = $expr;
        while (true) {
            if ($current instanceof Expr\ArrayDimFetch) {
                // Writing a dimension of an object goes through ArrayAccess::offsetSet().
                $throughObject = $throughObject || $scope->getType($current->var)->isObject()->yes();
                $suffix = '[' . ($current->dim === null ? '' : '...') . ']' . $suffix;
                $current = $current->var;
                continue;
            }
            if ($current instanceof Expr\PropertyFetch || $current instanceof Expr\NullsafePropertyFetch) {
                $throughObject = true;
                $arrow = $current instanceof Expr\NullsafePropertyFetch ? '?->' : '->';
                $suffix = $arrow . ($current->name instanceof Node\Identifier ? $current->name->toString() : '{...}') . $suffix;
                $current = $current->var;
                continue;
            }
            break;
        }

        if (!$current instanceof Expr\Variable || !is_string($current->name) || $current->name === 'this') {
            return null;
        }

        return new VariablePath($current->name, $expr, $throughObject, '$' . $current->name . $suffix);
    }

    public static function rootThisProperty(Expr $expr, Scope $scope): ?WriteTarget
    {
        while ($expr instanceof Expr\ArrayDimFetch) {
            $expr = $expr->var;
        }

        if (!$expr instanceof Expr\PropertyFetch
            || !$expr->var instanceof Expr\Variable
            || $expr->var->name !== 'this'
        ) {
            return null;
        }

        if ($expr->name instanceof Node\Identifier) {
            return new WriteTarget($expr->name->toString(), $expr);
        }

        $names = $scope->getType($expr->name)->getConstantStrings();

        return new WriteTarget(count($names) === 1 ? $names[0]->getValue() : null, $expr);
    }
}
