<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PhpstanFunctional\Support\ExplicitMutationChecker;
use PhpstanFunctional\Support\WriteTargetExtractor;

/**
 * functional.explicitMutation — `foreach ($xs as $this->current)` and
 * `foreach ($xs as $this->key => [$this->a, $this->b])` write `$this` properties
 * on every iteration.
 *
 * @implements Rule<Foreach_>
 */
final readonly class ExplicitMutationForeachRule implements Rule
{
    public function __construct(
        private ExplicitMutationChecker $checker,
    ) {}

    public function getNodeType(): string
    {
        return Foreach_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $targets = $node->keyVar === null ? [] : WriteTargetExtractor::targets($node->keyVar, $scope);

        return $this->checker->check([...$targets, ...WriteTargetExtractor::targets($node->valueVar, $scope)], $scope);
    }
}
