<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.invalidMutable (method side) — misuse of #[Mutates] / #[Mutable] on
 * methods and their non-promoted parameters:
 *
 * - #[Mutates] without a reason, with a blank reason, or with an unresolvable reason;
 * - #[Mutates] repeated on the same method;
 * - #[Mutable] on a method (it marks properties);
 * - #[Mutable] / #[Mutates] on a non-promoted parameter (parameter targets are Next,
 *   design §6.2). Promoted parameters are properties and are checked by
 *   InvalidMutablePropertyRule.
 *
 * @implements Rule<InClassMethodNode>
 */
final readonly class InvalidMutatesMethodRule implements Rule
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $classReflection = $node->getClassReflection();
        $method = $node->getMethodReflection();
        $className = $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName();
        $subject = sprintf('method %s::%s()', $className, $method->getName());
        $attributes = $method->getAttributes();

        $errors = [];
        if (MutabilityAttributes::has($attributes, MutabilityAttributes::MUTABLE)) {
            $errors[] = RuleErrorBuilder::message(sprintf('#[Mutable] is not allowed on %s; it marks properties.', $subject))
                ->identifier(InvalidMutablePropertyRule::IDENTIFIER)
                ->tip('Use #[Mutates] on methods that write #[Mutable] properties.')
                ->build();
        }

        $mutates = MutabilityAttributes::filter($attributes, MutabilityAttributes::MUTATES);
        if (count($mutates) > 1) {
            $errors[] = RuleErrorBuilder::message(sprintf('#[Mutates] is declared more than once on %s.', $subject))
                ->identifier(InvalidMutablePropertyRule::IDENTIFIER)
                ->build();
        }

        foreach ($mutates as $attribute) {
            $error = InvalidMutablePropertyRule::reasonError('#[Mutates]', $subject, MutabilityAttributes::reasonStatus($attribute));
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        foreach ($node->getOriginalNode()->params as $param) {
            if ($param->flags !== 0 || !$param->var instanceof Node\Expr\Variable || !is_string($param->var->name)) {
                continue;
            }
            foreach ($param->attrGroups as $attrGroup) {
                foreach ($attrGroup->attrs as $attr) {
                    $name = $attr->name->toString();
                    if (strcasecmp($name, MutabilityAttributes::MUTABLE) !== 0 && strcasecmp($name, MutabilityAttributes::MUTATES) !== 0) {
                        continue;
                    }
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '#[%s] is not allowed on parameter $%s of %s; only properties (incl. promoted constructor parameters) are supported.',
                        MutabilityAttributes::shortName($name),
                        $param->var->name,
                        $subject,
                    ))
                        ->identifier(InvalidMutablePropertyRule::IDENTIFIER)
                        ->line($param->getStartLine())
                        ->build();
                }
            }
        }

        return $errors;
    }
}
