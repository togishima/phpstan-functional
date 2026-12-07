<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;

/**
 * Finds writes to local variables (functional.noReassignment): assignments (including
 * destructuring), compound assignments, `++`/`--`, `unset`, foreach targets, and the same
 * forms on an array dimension of the variable (`$xs[] = 1`, `unset($xs['k'])`), which give
 * the variable a new array value.
 *
 * Not writes here: writes through an object (`$o->x = 1`, `$arrayAccess['k'] = 1`; those
 * are object mutation, see functional.immutableParameter / explicitMutation), `$this`,
 * superglobals, dynamic names (`$$name`), reference assignment (`$a = &$b`), by-reference
 * arguments (`sort($xs)`), `catch (E $e)`, `static`/`global` declarations, `list()` in
 * `foreach` reported as a virtual assignment by PHPStan 2.4 (the Foreach_ node covers it).
 */
final class LocalWriteFinder
{
    private const array SUPERGLOBALS = [
        'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV',
    ];

    /**
     * Writes performed by $node itself (not by its children).
     *
     * @return list<LocalWrite>
     */
    public static function find(Node $node): array
    {
        if ($node instanceof Expr\Assign) {
            return $node->expr instanceof VirtualNode ? [] : self::writes($node->var, LocalWriteForm::Assign);
        }
        if ($node instanceof Expr\AssignOp) {
            return self::writes($node->var, LocalWriteForm::Compound);
        }
        if ($node instanceof Expr\PreInc || $node instanceof Expr\PostInc) {
            return self::writes($node->var, LocalWriteForm::Increment);
        }
        if ($node instanceof Expr\PreDec || $node instanceof Expr\PostDec) {
            return self::writes($node->var, LocalWriteForm::Decrement);
        }
        if ($node instanceof Stmt\Unset_) {
            $writes = [];
            foreach ($node->vars as $var) {
                $writes = [...$writes, ...self::writes($var, LocalWriteForm::Unset)];
            }

            return $writes;
        }
        if ($node instanceof Stmt\Foreach_) {
            $writes = $node->keyVar === null ? [] : self::writes($node->keyVar, LocalWriteForm::Foreach);

            return [...$writes, ...self::writes($node->valueVar, LocalWriteForm::Foreach)];
        }

        return [];
    }

    /**
     * Writes that may run more than once per entry into the loop: the condition, the
     * step expressions and the body (not `for` initializers or the `foreach` subject and
     * targets, which run with the loop-entry scope). Nested loops are included; closures,
     * arrow functions, functions and classes are not (they have their own variables).
     *
     * @return list<LocalWrite>
     */
    public static function inLoop(Stmt\For_|Stmt\While_|Stmt\Do_|Stmt\Foreach_ $loop): array
    {
        $parts = match (true) {
            $loop instanceof Stmt\For_ => [...$loop->cond, ...$loop->loop, ...$loop->stmts],
            $loop instanceof Stmt\While_, $loop instanceof Stmt\Do_ => [$loop->cond, ...$loop->stmts],
            default => $loop->stmts,
        };

        $writes = [];
        foreach ($parts as $part) {
            $writes = [...$writes, ...self::walk($part)];
        }

        return $writes;
    }

    /**
     * The path description (`$xs[...]`) of a write that is analysed in this scope, or null
     * when the write goes through an object (`$arrayAccess['k'] = 1`).
     */
    public static function describeTarget(LocalWrite $write, Scope $scope): ?string
    {
        $path = WriteTargetExtractor::rootVariable($write->target, $scope);

        return $path === null || $path->throughObject ? null : $path->description;
    }

    /**
     * Code directly in a function, method, property hook, closure or arrow function.
     * File-level code (whose variables are globals) is not analysed.
     */
    public static function isInFunction(Scope $scope): bool
    {
        return $scope->isInAnonymousFunction() || $scope->getFunction() !== null;
    }

    /**
     * `parameter` for a parameter of the innermost function or closure, otherwise
     * `variable` (including variables a closure captures with `use`).
     */
    public static function variableKind(string $variable, Scope $scope): string
    {
        $closure = $scope->getAnonymousFunctionReflection();
        if ($closure !== null) {
            foreach ($closure->getParameters() as $parameter) {
                if ($parameter->getName() === $variable) {
                    return 'parameter';
                }
            }

            return 'variable';
        }

        return isset(FunctionParameters::of($scope)[$variable]) ? 'parameter' : 'variable';
    }

    /**
     * e.g. `App\total()`, `App\Order::cancel()`, `a closure in App\Order::cancel()`.
     */
    public static function where(Scope $scope): string
    {
        $function = $scope->getFunction() === null ? null : FunctionParameters::describe($scope);
        if (!$scope->isInAnonymousFunction()) {
            return $function ?? 'file-level code';
        }

        return $function === null ? 'a closure' : 'a closure in ' . $function;
    }

    /**
     * @return list<LocalWrite>
     */
    private static function walk(Node $node): array
    {
        if ($node instanceof Node\FunctionLike || $node instanceof Stmt\ClassLike) {
            return [];
        }

        $writes = self::find($node);
        foreach ($node->getSubNodeNames() as $name) {
            $sub = $node->{$name};
            foreach (is_array($sub) ? $sub : [$sub] as $child) {
                if ($child instanceof Node) {
                    $writes = [...$writes, ...self::walk($child)];
                }
            }
        }

        return $writes;
    }

    /**
     * @return list<LocalWrite>
     */
    private static function writes(Expr $var, LocalWriteForm $form): array
    {
        $writes = [];
        foreach (WriteTargetExtractor::leaves($var) as $leaf) {
            $root = $leaf;
            while ($root instanceof Expr\ArrayDimFetch) {
                $root = $root->var;
            }
            if (!$root instanceof Expr\Variable
                || !is_string($root->name)
                || $root->name === 'this'
                || in_array($root->name, self::SUPERGLOBALS, true)
            ) {
                continue;
            }
            $writes[] = new LocalWrite($root->name, $leaf, $root->getStartFilePos(), $form);
        }

        return $writes;
    }
}
