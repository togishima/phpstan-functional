<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr\AssignRef;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReference — reference assignment `$a = &$b` (incl. `$this->x = &$y`,
 * which functional.explicitMutation deliberately leaves to this rule).
 *
 * @implements Rule<AssignRef>
 */
final readonly class NoReferenceAssignRule implements Rule
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return AssignRef::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        return [
            RuleErrorBuilder::message('Reference assignment (=&) is not allowed.')
                ->identifier(NoReferenceRule::IDENTIFIER)
                ->tip('Assign the value; references make two names change together.')
                ->build(),
        ];
    }
}
