<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Support;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Test helper: RuleTestCase accepts one rule, but some identifiers are implemented by
 * several Rule classes (one per node type). This dispatches to each like the registry.
 *
 * @implements Rule<Node>
 */
final readonly class CompositeRule implements Rule
{
    /**
     * @param list<Rule<covariant Node>> $rules
     */
    public function __construct(
        private array $rules,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];
        foreach ($this->rules as $rule) {
            $nodeType = $rule->getNodeType();
            if ($node instanceof $nodeType) {
                $errors = [...$errors, ...$rule->processNode($node, $scope)];
            }
        }

        return $errors;
    }
}
