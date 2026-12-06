<?php

declare(strict_types=1);

namespace PhpstanFunctional\Collector;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PhpstanFunctional\Support\FunctionParameters;
use PhpstanFunctional\Support\ParameterMutationFinder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.immutableParameter — candidate parameter modifications inside closures and
 * arrow functions. A candidate is kept when its root variable is a parameter of the
 * innermost closure ('own') or of the enclosing named function ('function'); the
 * decision is made in ImmutableParameterClosureRule.
 *
 * @implements Collector<Node, list<array{variable: string, kind: string, what: string, line: int, pos: int, own: bool, function: string|null}>>
 */
final readonly class ClosureParameterMutationCollector implements Collector
{
    public function __construct(
        private ScopeFilter $scopeFilter,
        private ParameterMutationFinder $finder,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope)
    {
        if (!$scope->isInAnonymousFunction()) {
            return null;
        }

        $mutations = $this->finder->find($node, $scope);
        if ($mutations === [] || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return null;
        }

        $own = [];
        foreach ($scope->getAnonymousFunctionReflection()->getParameters() as $parameter) {
            $own[$parameter->getName()] = true;
        }
        $functionParameters = FunctionParameters::of($scope);

        $candidates = [];
        foreach ($mutations as $mutation) {
            $isOwn = isset($own[$mutation->variable]);
            if (!$isOwn && !isset($functionParameters[$mutation->variable])) {
                continue;
            }
            $candidates[] = [
                'variable' => $mutation->variable,
                'kind' => $mutation->kind->value,
                'what' => $mutation->what,
                'line' => $mutation->node->getStartLine(),
                'pos' => $mutation->node->getStartFilePos(),
                'own' => $isOwn,
                'function' => $isOwn ? null : FunctionParameters::describe($scope),
            ];
        }

        return $candidates === [] ? null : $candidates;
    }
}
