<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;

/**
 * Normalizes the left-hand side of a write to the `$this->property` roots it writes.
 *
 * - Array dimensions are unwrapped: `$this->items[0]['a'][] = 1` writes `$this->items`.
 * - Destructuring (`[...]` / `list(...)`, nested and keyed) yields one target per element.
 * - Writes whose root is not a property fetched directly on `$this` are not targets:
 *   `$this->child->prop`, `$this->items[0]->prop`, `$local[] = 1`, `self::$x`.
 * - `$this->{expr}` resolves to a name when `expr` is a single constant string,
 *   otherwise the target is unknown (propertyName = null).
 */
final class WriteTargetExtractor
{
    /**
     * @return list<WriteTarget>
     */
    public static function targets(Expr $var, Scope $scope): array
    {
        if ($var instanceof Expr\List_ || $var instanceof Expr\Array_) {
            $targets = [];
            foreach ($var->items as $item) {
                if ($item !== null) {
                    $targets = [...$targets, ...self::targets($item->value, $scope)];
                }
            }

            return $targets;
        }

        $target = self::rootThisProperty($var, $scope);

        return $target === null ? [] : [$target];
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
