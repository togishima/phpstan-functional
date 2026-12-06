<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;

/**
 * Finds operations that modify a value rooted at a variable (design §6.2). It does not
 * decide whether the variable is a parameter or whether the parameter is exempt; see
 * ImmutableParameterRule and the closure collectors.
 *
 * 1. Writes into an object reached from the variable (VariablePath::$throughObject):
 *    `$p->x = 1`, compound assignments, `++`/`--`, `$p->items[] = 1`, `$p['k'] = 1` on an
 *    ArrayAccess object, destructuring, `unset($p->x)`, foreach targets. Writes that only
 *    change the function's own copy (`$p = ...`, `$array[] = ...`) are not mutations.
 * 2. Calls `$p->m()` / `$p?->m()` / `$p->child->m()` where m() carries #[Mutates] on any
 *    declaration in the receiver class's hierarchy (class, parents, interfaces, traits).
 *    Resolved through the receiver's type; for a union, any branch with #[Mutates] counts.
 *    Dynamic names, unknown receiver types and methods that do not exist are skipped.
 * 3. Arguments rooted at the variable (bare `$p` or a path) passed to a parameter that is
 *    by reference (`sort($p)`, `preg_match($re, $s, $p)`) or carries #[Mutable], for
 *    functions, methods, static methods and constructors that PHPStan resolves. Arguments
 *    after an unpacked `...$args` and first-class callables are skipped; #[Mutable] is
 *    only read from callees with a single signature variant (all user-defined ones).
 */
final readonly class ParameterMutationFinder
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
    ) {}

    /**
     * @return list<ParameterMutation>
     */
    public function find(Node $node, Scope $scope): array
    {
        if ($node instanceof Expr\Assign) {
            // PHPStan 2.4 adds a virtual Assign for `foreach (... as [...])`; the Foreach_
            // node is handled below, so skip it to report each target once.
            return $node->expr instanceof VirtualNode ? [] : $this->writes($node->var, $scope, 'Write to %s');
        }
        if ($node instanceof Expr\AssignOp
            || $node instanceof Expr\PreInc || $node instanceof Expr\PostInc
            || $node instanceof Expr\PreDec || $node instanceof Expr\PostDec
        ) {
            return $this->writes($node->var, $scope, 'Write to %s');
        }
        if ($node instanceof Stmt\Unset_) {
            $mutations = [];
            foreach ($node->vars as $var) {
                $mutations = [...$mutations, ...$this->writes($var, $scope, 'unset(%s)')];
            }

            return $mutations;
        }
        if ($node instanceof Stmt\Foreach_) {
            $mutations = $node->keyVar === null ? [] : $this->writes($node->keyVar, $scope, 'Write to %s');

            return [...$mutations, ...$this->writes($node->valueVar, $scope, 'Write to %s')];
        }
        // PHPStan (2.1.18 – 2.4) processes `$p?->m()` as the NullsafeMethodCall and again as a
        // plain MethodCall twin; only the twin is analysed so each call is reported once.
        if ($node instanceof Expr\MethodCall) {
            return [...$this->mutatesCall($node, $scope), ...$this->arguments($node, $scope)];
        }
        if ($node instanceof Expr\FuncCall || $node instanceof Expr\StaticCall || $node instanceof Expr\New_) {
            return $this->arguments($node, $scope);
        }

        return [];
    }

    /**
     * @return list<ParameterMutation>
     */
    private function writes(Expr $var, Scope $scope, string $format): array
    {
        $mutations = [];
        foreach (WriteTargetExtractor::leaves($var) as $leaf) {
            $path = WriteTargetExtractor::rootVariable($leaf, $scope);
            if ($path !== null && $path->throughObject) {
                $mutations[] = new ParameterMutation(
                    $path->variable,
                    ParameterMutationKind::Write,
                    sprintf($format, $path->description),
                    $leaf,
                );
            }
        }

        return $mutations;
    }

    /**
     * @return list<ParameterMutation>
     */
    private function mutatesCall(Expr\MethodCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Identifier) {
            return [];
        }
        $path = WriteTargetExtractor::rootVariable($node->var, $scope);
        if ($path === null) {
            return [];
        }

        $methodName = $node->name->toString();
        foreach ($scope->getType($node->var)->getObjectClassReflections() as $class) {
            foreach ($class->getAncestors() as $ancestor) {
                if (!$ancestor->hasNativeMethod($methodName)) {
                    continue;
                }
                $method = $ancestor->getNativeMethod($methodName);
                if (MutabilityAttributes::has($method->getAttributes(), MutabilityAttributes::MUTATES)) {
                    return [new ParameterMutation(
                        $path->variable,
                        ParameterMutationKind::MutatesCall,
                        sprintf('Call to #[Mutates] method %s::%s()', $method->getDeclaringClass()->getDisplayName(), $method->getName()),
                        $node,
                    )];
                }
            }
        }

        return [];
    }

    /**
     * @return list<ParameterMutation>
     */
    private function arguments(Expr\CallLike $node, Scope $scope): array
    {
        if ($node->isFirstClassCallable()) {
            return [];
        }
        $callee = $this->callee($node, $scope);
        if ($callee === null) {
            return [];
        }
        [$description, $variants, $namedVariants] = $callee;

        $args = $node->getArgs();
        $selected = ParametersAcceptorSelector::selectFromArgs($scope, $args, $variants, $namedVariants)->getParameters();
        $declared = count($variants) === 1 ? $variants[0]->getParameters() : null;
        if ($selected === []) {
            return [];
        }

        $mutations = [];
        foreach ($args as $position => $arg) {
            if ($arg->unpack) {
                break;
            }
            $index = $this->parameterIndex($arg, $position, $selected);
            if ($index === null) {
                continue;
            }
            $path = WriteTargetExtractor::rootVariable($arg->value, $scope);
            if ($path === null) {
                continue;
            }
            $parameter = $selected[$index];
            if ($parameter->passedByReference()->yes()) {
                $mutations[] = new ParameterMutation(
                    $path->variable,
                    ParameterMutationKind::ByReference,
                    sprintf('Passing %s by reference to parameter &$%s of %s', $path->description, $parameter->getName(), $description),
                    $arg,
                );
                continue;
            }
            $declaredParameter = $declared[$index] ?? null;
            if ($declaredParameter !== null
                && MutabilityAttributes::has($declaredParameter->getAttributes(), MutabilityAttributes::MUTABLE)
            ) {
                $mutations[] = new ParameterMutation(
                    $path->variable,
                    ParameterMutationKind::MutableArgument,
                    sprintf('Passing %s to #[Mutable] parameter $%s of %s', $path->description, $declaredParameter->getName(), $description),
                    $arg,
                );
            }
        }

        return $mutations;
    }

    /**
     * @param list<\PHPStan\Reflection\ParameterReflection> $parameters
     */
    private function parameterIndex(Node\Arg $arg, int $position, array $parameters): ?int
    {
        if ($arg->name !== null) {
            foreach ($parameters as $index => $parameter) {
                if ($parameter->getName() === $arg->name->toString()) {
                    return $index;
                }
            }

            return null;
        }

        if (array_key_exists($position, $parameters)) {
            return $position;
        }
        $last = count($parameters) - 1;

        return $parameters[$last]->isVariadic() ? $last : null;
    }

    /**
     * @return array{string, list<\PHPStan\Reflection\ExtendedParametersAcceptor>, list<\PHPStan\Reflection\ExtendedParametersAcceptor>|null}|null
     */
    private function callee(Expr\CallLike $node, Scope $scope): ?array
    {
        $reflection = null;
        if ($node instanceof Expr\FuncCall) {
            if ($node->name instanceof Node\Name && $this->reflectionProvider->hasFunction($node->name, $scope)) {
                $reflection = $this->reflectionProvider->getFunction($node->name, $scope);
            }
        } elseif ($node instanceof Expr\MethodCall) {
            if ($node->name instanceof Node\Identifier) {
                $reflection = $this->method($scope->getType($node->var), $node->name->toString(), $scope);
            }
        } elseif ($node instanceof Expr\StaticCall) {
            if ($node->class instanceof Node\Name && $node->name instanceof Node\Identifier) {
                $reflection = $this->method(new ObjectType($scope->resolveName($node->class)), $node->name->toString(), $scope);
            }
        } elseif ($node instanceof Expr\New_ && $node->class instanceof Node\Name) {
            $className = $scope->resolveName($node->class);
            if ($this->reflectionProvider->hasClass($className)) {
                $class = $this->reflectionProvider->getClass($className);
                $reflection = $class->hasConstructor() ? $class->getConstructor() : null;
            }
        }

        if ($reflection === null) {
            return null;
        }

        $description = $reflection instanceof FunctionReflection
            ? $reflection->getName() . '()'
            : sprintf('%s::%s()', $reflection->getDeclaringClass()->getDisplayName(), $reflection->getName());

        return [$description, $reflection->getVariants(), $reflection->getNamedArgumentsVariants()];
    }

    private function method(\PHPStan\Type\Type $type, string $name, Scope $scope): ?ExtendedMethodReflection
    {
        return $type->hasMethod($name)->yes() ? $scope->getMethodReflection($type, $name) : null;
    }
}
