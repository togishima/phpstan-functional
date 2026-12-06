<?php

declare(strict_types=1);

namespace PhpstanFunctional\Collector;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.immutableParameter — records each closure / arrow function: its source range,
 * its parameters, which of them carry #[Mutable] (read from the AST; names are resolved),
 * and its `use` variables. ImmutableParameterClosureRule joins this with the candidates of
 * ClosureParameterMutationCollector.
 *
 * @implements Collector<Node\FunctionLike, array{start: int, end: int, arrow: bool, params: list<string>, mutable: list<string>, uses: list<string>}>
 */
final readonly class ClosureStructureCollector implements Collector
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return Node\FunctionLike::class;
    }

    public function processNode(Node $node, Scope $scope)
    {
        if (!$node instanceof Expr\Closure && !$node instanceof Expr\ArrowFunction) {
            return null;
        }
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return null;
        }

        $params = [];
        $mutable = [];
        foreach ($node->params as $param) {
            if (!$param->var instanceof Expr\Variable || !is_string($param->var->name)) {
                continue;
            }
            $params[] = $param->var->name;
            foreach ($param->attrGroups as $attrGroup) {
                foreach ($attrGroup->attrs as $attr) {
                    if (strcasecmp($attr->name->toString(), MutabilityAttributes::MUTABLE) === 0) {
                        $mutable[] = $param->var->name;
                    }
                }
            }
        }

        $uses = [];
        if ($node instanceof Expr\Closure) {
            foreach ($node->uses as $use) {
                if (is_string($use->var->name)) {
                    $uses[] = $use->var->name;
                }
            }
        }

        return [
            'start' => $node->getStartFilePos(),
            'end' => $node->getEndFilePos(),
            'arrow' => $node instanceof Expr\ArrowFunction,
            'params' => $params,
            'mutable' => array_values(array_unique($mutable)),
            'uses' => $uses,
        ];
    }
}
