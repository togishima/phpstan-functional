<?php

declare(strict_types=1);

namespace PhpstanFunctional\Collector;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\VirtualNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\TypeCombinator;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Support\WriteTargetExtractor;

/**
 * functional.hiddenMutation (experimental) — records the per-file facts HiddenMutationRule
 * propagates over the call graph (ADR 0002, Narrowed-Go):
 *
 * - `method`: every class method (key, display name, #[Mutates], constructor);
 * - `write`: writes rooted at `$this` inside an instance method. `nested` writes go through a
 *   child object (`$this->child->prop = 1`, `$this->items[0]->qty++`) and are reported by
 *   HiddenMutationRule; direct writes (`$this->count++`, `$this->items[] = 1`) are
 *   functional.explicitMutation's and only make the method a mutation seed;
 * - `call`: calls on a receiver rooted at `$this` (`$this->m()`, `$this->child->m()`,
 *   `$this->items[0]->m()`, `self::/static::/parent::m()`) with every non-static target
 *   method PHPStan resolves for the receiver type.
 *
 * Calls on parameters, locals, call results (`$this->child()->m()`), dynamic names and
 * receivers PHPStan cannot resolve are not recorded. Property hooks are not analysed.
 *
 * @phpstan-type MethodEvent array{kind: 'method', key: string, display: string, mutates: bool, ctor: bool}
 * @phpstan-type Site array{caller: string, where: string, callerMutates: bool, ctor: bool, closure: bool, report: bool, file: string, line: int, pos: int, what: string}
 * @phpstan-type WriteEvent array{kind: 'write', nested: bool, site: Site}
 * @phpstan-type Target array{key: string, display: string, mutates: bool}
 * @phpstan-type CallEvent array{kind: 'call', targets: list<Target>, site: Site}
 * @phpstan-type MutationEvent MethodEvent|WriteEvent|CallEvent
 *
 * @implements Collector<Node, list<MutationEvent>>
 */
final readonly class MutationCollector implements Collector
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope)
    {
        if (!$scope->isInClass()) {
            return null;
        }

        if ($node instanceof Stmt\ClassMethod) {
            $class = $scope->getClassReflection();
            $name = $node->name->toString();
            if (!$class->hasNativeMethod($name)) {
                return null;
            }
            $method = $class->getNativeMethod($name);

            return [[
                'kind' => 'method',
                'key' => self::key($class->getName(), $method->getName()),
                'display' => self::display($class, $method->getName()),
                'mutates' => MutabilityAttributes::has($method->getAttributes(), MutabilityAttributes::MUTATES),
                'ctor' => strcasecmp($method->getName(), '__construct') === 0,
            ]];
        }

        $writes = self::writtenExpressions($node);
        $isCall = $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall;
        if ($writes === [] && !$isCall) {
            return null;
        }

        $function = $scope->getFunction();
        $functionName = $scope->getFunctionName();
        // Property hooks are named `$property::set`.
        if ($function === null || $functionName === null || str_contains($functionName, '::')) {
            return null;
        }

        $events = [];
        foreach ($writes as $written) {
            $depth = self::thisPropertyDepth($written);
            if ($depth === null || $depth === 0) {
                continue;
            }
            $events[] = [
                'kind' => 'write',
                'nested' => $depth > 1,
                'site' => $this->site($scope, $functionName, $written, self::describe($written)),
            ];
        }

        if ($isCall) {
            $call = $this->call($node, $scope, $functionName);
            if ($call !== null) {
                $events[] = $call;
            }
        }

        return $events === [] ? null : $events;
    }

    public static function key(string $class, string $method): string
    {
        return strtolower($class . '::' . $method);
    }

    /**
     * @return CallEvent|null
     */
    private function call(Node $node, Scope $scope, string $functionName): ?array
    {
        if (($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
            && $node->name instanceof Node\Identifier
            && self::thisPropertyDepth($node->var) !== null
        ) {
            $name = $node->name->toString();
            // Only the non-null part receives the call (`$a?->m()`, or `$a->m()` on a nullable
            // property). PHPStan 2.1.18 resolves no class reflections for `Item|null` at all.
            $classes = TypeCombinator::removeNull($scope->getType($node->var))->getObjectClassReflections();
            $what = self::describe($node->var) . ($node instanceof Expr\NullsafeMethodCall ? '?->' : '->') . $name . '()';
        } elseif ($node instanceof Expr\StaticCall
            && $node->class instanceof Node\Name
            && $node->name instanceof Node\Identifier
        ) {
            $name = $node->name->toString();
            $keyword = strtolower($node->class->toString());
            $class = $scope->getClassReflection();
            if ($class === null) {
                return null;
            }
            if ($keyword === 'parent') {
                $class = $class->getParentClass();
            } elseif ($keyword !== 'self' && $keyword !== 'static') {
                return null;
            }
            $classes = $class === null ? [] : [$class];
            $what = $node->class->toString() . '::' . $name . '()';
        } else {
            return null;
        }

        $targets = [];
        foreach ($classes as $class) {
            if (!$class->hasMethod($name)) {
                continue;
            }
            $method = $class->getMethod($name, $scope);
            if ($method->isStatic()) {
                continue;
            }
            $declaring = $method->getDeclaringClass();
            $key = self::key($declaring->getName(), $method->getName());
            $targets[$key] = [
                'key' => $key,
                'display' => self::display($declaring, $method->getName()),
                'mutates' => MutabilityAttributes::has($method->getAttributes(), MutabilityAttributes::MUTATES),
            ];
        }
        if ($targets === []) {
            return null;
        }
        ksort($targets);

        return [
            'kind' => 'call',
            'targets' => array_values($targets),
            'site' => $this->site($scope, $functionName, $node, $what),
        ];
    }

    /**
     * @return Site
     */
    private function site(Scope $scope, string $functionName, Node $node, string $what): array
    {
        $class = $scope->getClassReflection();
        $function = $scope->getFunction();
        if ($class === null || $function === null) {
            throw new \LogicException('Sites are only recorded inside class methods.');
        }

        return [
            'caller' => self::key($class->getName(), $functionName),
            'where' => self::display($class, $functionName),
            'callerMutates' => MutabilityAttributes::has($function->getAttributes(), MutabilityAttributes::MUTATES),
            'ctor' => strcasecmp($functionName, '__construct') === 0,
            'closure' => $scope->isInAnonymousFunction(),
            'report' => $this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile()),
            'file' => $scope->getFile(),
            'line' => $node->getStartLine(),
            'pos' => $node->getStartFilePos(),
            'what' => $what,
        ];
    }

    private static function display(ClassReflection $class, string $method): string
    {
        return ($class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName()) . '::' . $method . '()';
    }

    /**
     * The expressions a node writes (each destructuring element separately).
     *
     * @return list<Expr>
     */
    private static function writtenExpressions(Node $node): array
    {
        // PHPStan 2.4 dispatches a virtual Assign for `foreach ($xs as [...])`; the Foreach_
        // branch below covers it on both 2.1.18 and 2.4.
        if ($node instanceof Expr\Assign && $node->expr instanceof VirtualNode) {
            return [];
        }
        // Reference assignment (`$this->child->x = &$y`) is functional.noReference's.
        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignOp
            || $node instanceof Expr\PreInc || $node instanceof Expr\PostInc
            || $node instanceof Expr\PreDec || $node instanceof Expr\PostDec
        ) {
            return WriteTargetExtractor::leaves($node->var);
        }
        if ($node instanceof Stmt\Unset_) {
            return array_values($node->vars);
        }
        if ($node instanceof Stmt\Foreach_) {
            $vars = WriteTargetExtractor::leaves($node->valueVar);

            return $node->keyVar === null ? $vars : [$node->keyVar, ...$vars];
        }

        return [];
    }

    /**
     * Number of property fetches between `$this` and the written location, or null when the
     * expression is not rooted at `$this` through property fetches and array dimensions only.
     * `$this->count` is 1 (direct), `$this->child->prop` and `$this->items[0]->qty` are 2.
     */
    private static function thisPropertyDepth(Expr $expr): ?int
    {
        $depth = 0;
        while (true) {
            if ($expr instanceof Expr\ArrayDimFetch) {
                $expr = $expr->var;
                continue;
            }
            if ($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch) {
                $depth++;
                $expr = $expr->var;
                continue;
            }
            break;
        }

        return $expr instanceof Expr\Variable && $expr->name === 'this' ? $depth : null;
    }

    private static function describe(Expr $expr): string
    {
        if ($expr instanceof Expr\ArrayDimFetch) {
            return self::describe($expr->var) . '[' . ($expr->dim === null ? '' : '...') . ']';
        }
        if ($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch) {
            $arrow = $expr instanceof Expr\NullsafePropertyFetch ? '?->' : '->';

            return self::describe($expr->var) . $arrow . ($expr->name instanceof Node\Identifier ? $expr->name->toString() : '{...}');
        }

        return '$this';
    }
}
