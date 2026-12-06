<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReference — by-reference array items: `$a = [&$x]` and by-reference
 * destructuring `[&$a, $b] = $xs` / `list(&$a) = $xs`.
 *
 * @implements Rule<ArrayItem>
 */
final readonly class NoReferenceArrayItemRule implements Rule
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return ArrayItem::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->byRef || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        return [
            RuleErrorBuilder::message('By-reference array item (&$value) is not allowed.')
                ->identifier(NoReferenceRule::IDENTIFIER)
                ->tip('Store or destructure values, not references.')
                ->build(),
        ];
    }
}
