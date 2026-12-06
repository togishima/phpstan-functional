<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\Php\PhpMethodFromParserNodeReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Rule\ExplicitMutationRule;

/**
 * Decides whether writes to `$this->property` roots are allowed (design §5.2).
 *
 * A write is allowed when, in this order:
 * 1. the property is native readonly (incl. readonly class): initialization rules for
 *    readonly are PHP's and PHPStan core's, so they are not duplicated here;
 * 2. it is directly in the constructor body (not in a closure inside it);
 * 3. it writes the backing store of a property from that property's own `set` hook;
 * 4. the enclosing method has #[Mutates] with a valid reason AND the written property
 *    has #[Mutable] (both sides required).
 *
 * Writes inside closures / arrow functions are never allowed: the Scope reports the
 * enclosing method there (ADR 0001 (d) 3), so the closure is detected explicitly and
 * does not inherit the method's permission. Dynamic targets (`$this->{$name}`) can never
 * be matched to a #[Mutable] property and are always reported outside the constructor.
 *
 * Only the write is reported here. Problems with the property declaration itself
 * (missing #[Mutable], invalid reason, ...) belong to functional.requireReadonly and
 * functional.invalidMutable, which report on the declaration, so no node gets two of
 * our diagnostics.
 */
final readonly class ExplicitMutationChecker
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    /**
     * @param list<WriteTarget> $targets
     * @return list<IdentifierRuleError>
     */
    public function check(array $targets, Scope $scope): array
    {
        if ($targets === [] || !$scope->isInClass()) {
            return [];
        }

        $function = $scope->getFunction();
        if ($function === null || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $class = $scope->getClassReflection();
        $className = $class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName();
        $isHook = $function instanceof PhpMethodFromParserNodeReflection && $function->isPropertyHook();
        $functionName = $scope->getFunctionName() ?? $function->getName();
        // Hook functions are named `$property::set` / `$property::get`.
        $where = $className . '::' . ($isHook ? $functionName : $functionName . '()');

        $errors = [];
        foreach ($targets as $target) {
            $property = $target->propertyName !== null && $class->hasNativeProperty($target->propertyName)
                ? $class->getNativeProperty($target->propertyName)
                : null;

            if ($property !== null && $property->isReadOnly()) {
                continue;
            }

            if ($scope->isInAnonymousFunction()) {
                $errors[] = $this->error(
                    sprintf('Mutation of %s inside a closure in %s is not allowed.', $target->describe(), $where),
                    'Closures do not inherit #[Mutates] or the constructor exemption. Move the write into a method marked #[Mutates].',
                    $target,
                );
                continue;
            }

            if (!$isHook && strcasecmp($function->getName(), '__construct') === 0) {
                continue;
            }

            if ($target->propertyName === null) {
                $errors[] = $this->error(
                    sprintf('Mutation of dynamic property %s in %s has an unknown target and cannot be allowed by #[Mutates].', $target->describe(), $where),
                    'Write to a declared #[Mutable] property by name instead.',
                    $target,
                );
                continue;
            }

            if ($isHook
                && $function->getPropertyHookName() === 'set'
                && $function->getHookedPropertyName() === $target->propertyName
            ) {
                continue;
            }

            $functionAttributes = $function->getAttributes();
            if (!MutabilityAttributes::has($functionAttributes, MutabilityAttributes::MUTATES)) {
                $errors[] = $this->error(
                    sprintf('Mutation of %s requires #[Mutates] on %s.', $target->describe(), $where),
                    "Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].",
                    $target,
                );
                continue;
            }

            if (!MutabilityAttributes::hasValid($functionAttributes, MutabilityAttributes::MUTATES)) {
                $errors[] = $this->error(
                    sprintf('Mutation of %s requires #[Mutates] with a valid reason on %s.', $target->describe(), $where),
                    "Give #[Mutates] a non-empty reason, e.g. #[Mutates(reason: 'Record one event')]; functional.invalidMutable reports the attribute itself.",
                    $target,
                );
                continue;
            }

            if ($property === null || !MutabilityAttributes::has($property->getAttributes(), MutabilityAttributes::MUTABLE)) {
                $errors[] = $this->error(
                    sprintf(
                        'Mutation of %s requires #[Mutable] on property %s::$%s (%s has #[Mutates]).',
                        $target->describe(),
                        $className,
                        $target->propertyName,
                        $where,
                    ),
                    '#[Mutates] only allows writes to properties declared #[Mutable]; both declarations are required.',
                    $target,
                );
            }
        }

        return $errors;
    }

    private function error(string $message, string $tip, WriteTarget $target): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier(ExplicitMutationRule::IDENTIFIER)
            ->line($target->expr->getStartLine())
            ->tip($tip)
            ->build();
    }
}
