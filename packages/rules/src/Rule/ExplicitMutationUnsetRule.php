<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PhpstanFunctional\Support\ExplicitMutationChecker;
use PhpstanFunctional\Support\WriteTargetExtractor;

/**
 * functional.explicitMutation — `unset($this->prop)` and `unset($this->items[0])`.
 *
 * @implements Rule<Unset_>
 */
final readonly class ExplicitMutationUnsetRule implements Rule
{
    public function __construct(
        private ExplicitMutationChecker $checker,
    ) {}

    public function getNodeType(): string
    {
        return Unset_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $targets = [];
        foreach ($node->vars as $var) {
            $targets = [...$targets, ...WriteTargetExtractor::targets($var, $scope)];
        }

        return $this->checker->check($targets, $scope);
    }
}
