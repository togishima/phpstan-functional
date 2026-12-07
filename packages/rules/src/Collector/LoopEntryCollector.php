<?php

declare(strict_types=1);

namespace PhpstanFunctional\Collector;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PhpstanFunctional\Support\LocalWriteFinder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReassignment — for each `for`/`while`/`do`/`foreach` loop, the positions of
 * the local-variable writes that repeat inside it (LocalWriteFinder::inLoop()) and whether
 * each written variable is assigned when the loop is entered. PHPStan calls collectors on
 * the loop statement with the scope *before* the loop, so this state is not affected by
 * loop widening.
 *
 * @implements Collector<Stmt, array{start: int, end: int, positions: list<int>, entry: array<string, string>}>
 */
final readonly class LoopEntryCollector implements Collector
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return Stmt::class;
    }

    public function processNode(Node $node, Scope $scope)
    {
        if (!$node instanceof Stmt\For_
            && !$node instanceof Stmt\While_
            && !$node instanceof Stmt\Do_
            && !$node instanceof Stmt\Foreach_
        ) {
            return null;
        }

        $writes = LocalWriteFinder::inLoop($node);
        if ($writes === []
            || !LocalWriteFinder::isInFunction($scope)
            || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())
        ) {
            return null;
        }

        $positions = [];
        $entry = [];
        foreach ($writes as $write) {
            $positions[] = $write->position;
            $has = $scope->hasVariableType($write->variable);
            $entry[$write->variable] = $has->yes() ? 'yes' : ($has->no() ? 'no' : 'maybe');
        }

        return [
            'start' => $node->getStartFilePos(),
            'end' => $node->getEndFilePos(),
            'positions' => $positions,
            'entry' => $entry,
        ];
    }
}
