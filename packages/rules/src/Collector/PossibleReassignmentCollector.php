<?php

declare(strict_types=1);

namespace PhpstanFunctional\Collector;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PhpstanFunctional\Rule\NoReassignmentRule;
use PhpstanFunctional\Support\LocalWriteFinder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReassignment — records writes to a variable that PHPStan's Scope reports as
 * maybe assigned (`hasVariableType()` is maybe). NoReassignmentPossiblyAssignedRule decides
 * them with the loop-entry data of LoopEntryCollector.
 *
 * Skipped when the Scope allows any variable to exist (after `extract()`, `$$name`, ...),
 * because every name is then maybe assigned.
 *
 * @implements Collector<Node, list<array{variable: string, pos: int, line: int, message: string}>>
 */
final readonly class PossibleReassignmentCollector implements Collector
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
        $writes = LocalWriteFinder::find($node);
        if ($writes === []
            || $scope->canAnyVariableExist()
            || !LocalWriteFinder::isInFunction($scope)
            || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())
        ) {
            return null;
        }

        $candidates = [];
        foreach ($writes as $write) {
            $target = LocalWriteFinder::describeTarget($write, $scope);
            if ($target === null || !$scope->hasVariableType($write->variable)->maybe()) {
                continue;
            }
            $candidates[] = [
                'variable' => $write->variable,
                'pos' => $write->position,
                'line' => $write->target->getStartLine(),
                'message' => NoReassignmentRule::message($write, $target, $scope, true),
            ];
        }

        return $candidates === [] ? null : $candidates;
    }
}
