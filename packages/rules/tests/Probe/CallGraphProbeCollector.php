<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PhpstanFunctional\Support\MutabilityAttributes;

/**
 * P3 Probe 3 (test-only, not shipped): collects method declarations, override
 * #[Mutates] mismatches, call edges, nested $this->child->prop writes, and
 * dynamic method/callable invocations across files.
 *
 * @phpstan-type CallGraphEvent array{
 *     kind: 'method'|'call'|'nested_write'|'dynamic_method'|'dynamic_callable',
 *     id: string,
 *     line: int,
 *     hasMutates: bool,
 *     overridesWithoutMutates: list<string>,
 *     callee: string,
 *     calleeHasMutates: bool,
 *     calleeIsInterface: bool,
 * }
 *
 * @implements Collector<Node, list<CallGraphEvent>>
 */
final class CallGraphProbeCollector implements Collector
{
    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope)
    {
        if ($scope->getNamespace() !== 'Probe\\CallGraph' || !$scope->isInClass()) {
            return null;
        }

        $class = $scope->getClassReflection();

        if ($node instanceof Stmt\ClassMethod) {
            $methodName = $node->name->toString();
            $hasMutates = false;
            if ($class->hasNativeMethod($methodName)) {
                $hasMutates = MutabilityAttributes::has(
                    $class->getNativeMethod($methodName)->getAttributes(),
                    MutabilityAttributes::MUTATES,
                );
            }

            $overridesWithoutMutates = [];
            if ($hasMutates) {
                foreach ($class->getAncestors() as $ancestor) {
                    if ($ancestor->getName() === $class->getName() || !$ancestor->hasNativeMethod($methodName)) {
                        continue;
                    }
                    $ancestorHasMutates = MutabilityAttributes::has(
                        $ancestor->getNativeMethod($methodName)->getAttributes(),
                        MutabilityAttributes::MUTATES,
                    );
                    if (!$ancestorHasMutates) {
                        $overridesWithoutMutates[] = $ancestor->getName() . '::' . $methodName;
                    }
                }
            }

            return [[
                'kind' => 'method',
                'id' => $class->getName() . '::' . $methodName,
                'line' => $node->getStartLine(),
                'hasMutates' => $hasMutates,
                'overridesWithoutMutates' => $overridesWithoutMutates,
                'callee' => '',
                'calleeHasMutates' => false,
                'calleeIsInterface' => false,
            ]];
        }

        $fnName = $scope->getFunctionName();
        if ($fnName === null) {
            return null;
        }
        $caller = $class->getName() . '::' . $fnName;

        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            if (!$node->name instanceof Node\Identifier) {
                return [[
                    'kind' => 'dynamic_method',
                    'id' => $caller,
                    'line' => $node->getStartLine(),
                    'hasMutates' => false,
                    'overridesWithoutMutates' => [],
                    'callee' => '',
                    'calleeHasMutates' => false,
                    'calleeIsInterface' => false,
                ]];
            }

            $mName = $node->name->toString();
            $events = [];
            foreach ($scope->getType($node->var)->getObjectClassReflections() as $calleeClass) {
                if (!$calleeClass->hasMethod($mName)) {
                    continue;
                }
                $calleeMethod = $calleeClass->getMethod($mName, $scope);
                $calleeHasMutates = MutabilityAttributes::has(
                    $calleeMethod->getAttributes(),
                    MutabilityAttributes::MUTATES,
                );
                $events[] = [
                    'kind' => 'call',
                    'id' => $caller,
                    'line' => $node->getStartLine(),
                    'hasMutates' => false,
                    'overridesWithoutMutates' => [],
                    'callee' => $calleeClass->getName() . '::' . $mName,
                    'calleeHasMutates' => $calleeHasMutates,
                    'calleeIsInterface' => $calleeClass->isInterface(),
                ];
            }

            return $events === [] ? null : $events;
        }

        if ($node instanceof Expr\FuncCall && !$node->name instanceof Node\Name) {
            return [[
                'kind' => 'dynamic_callable',
                'id' => $caller,
                'line' => $node->getStartLine(),
                'hasMutates' => false,
                'overridesWithoutMutates' => [],
                'callee' => '',
                'calleeHasMutates' => false,
                'calleeIsInterface' => false,
            ]];
        }

        if ($node instanceof Expr\Assign && $this->isNestedThisWrite($node->var)) {
            return [[
                'kind' => 'nested_write',
                'id' => $caller,
                'line' => $node->getStartLine(),
                'hasMutates' => false,
                'overridesWithoutMutates' => [],
                'callee' => '',
                'calleeHasMutates' => false,
                'calleeIsInterface' => false,
            ]];
        }

        return null;
    }

    private function isNestedThisWrite(Expr $expr): bool
    {
        while ($expr instanceof Expr\ArrayDimFetch) {
            $expr = $expr->var;
        }
        if (!$expr instanceof Expr\PropertyFetch) {
            return false;
        }
        $root = $expr->var;
        while ($root instanceof Expr\PropertyFetch) {
            if ($root->var instanceof Expr\Variable && $root->var->name === 'this') {
                return true;
            }
            $root = $root->var;
        }

        return false;
    }
}
