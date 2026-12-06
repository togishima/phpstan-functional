<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.mutableStaticState — static property declarations of any visibility,
 * in classes, abstract/final classes, anonymous classes and traits (trait members are
 * reported once per using class). PHP has no readonly static properties, so every
 * static property is writable shared state. Constants are fine. #[Mutable] does not
 * exempt (design §5.5). Promoted constructor parameters cannot be static.
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class MutableStaticStateRule implements Rule
{
    public const string IDENTIFIER = 'functional.mutableStaticState';

    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->isStatic() || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $classReflection = $node->getClassReflection();

        return [
            RuleErrorBuilder::message(sprintf(
                'Static property %s::$%s is shared mutable state; static properties are not allowed.',
                $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName(),
                $node->getName(),
            ))
                ->identifier(self::IDENTIFIER)
                ->tip('Use a class constant for fixed values, or pass the state explicitly as an object.')
                ->build(),
        ];
    }
}
