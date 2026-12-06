<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\ReasonStatus;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.invalidMutable (property side) — misuse of #[Mutable] / #[Mutates] on
 * properties, including promoted constructor parameters:
 *
 * - #[Mutable] on a native readonly property or in a readonly class (contradiction);
 * - #[Mutable] without a reason, with a blank reason, or with a reason that does not
 *   resolve to one known string (see MutabilityAttributes);
 * - #[Mutable] repeated on the same property;
 * - #[Mutates] on a property (it marks methods).
 *
 * Static properties are skipped: they are reported by functional.mutableStaticState,
 * which #[Mutable] does not exempt.
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class InvalidMutablePropertyRule implements Rule
{
    public const string IDENTIFIER = 'functional.invalidMutable';

    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isStatic() || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $classReflection = $node->getClassReflection();
        if (!$classReflection->hasNativeProperty($node->getName())) {
            return [];
        }

        $attributes = $classReflection->getNativeProperty($node->getName())->getAttributes();
        $className = $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName();
        $subject = sprintf('property %s::$%s', $className, $node->getName());

        $errors = [];
        if (MutabilityAttributes::has($attributes, MutabilityAttributes::MUTATES)) {
            $errors[] = self::error(
                sprintf('#[Mutates] is not allowed on %s; it marks methods.', $subject),
                'Use #[Mutable] on the property and #[Mutates] on the methods that write it.',
            );
        }

        $mutables = MutabilityAttributes::filter($attributes, MutabilityAttributes::MUTABLE);
        if ($mutables === []) {
            return $errors;
        }

        if (count($mutables) > 1) {
            $errors[] = self::error(sprintf('#[Mutable] is declared more than once on %s.', $subject), null);
        }

        if ($node->isReadOnly()) {
            $errors[] = self::error(
                $classReflection->isReadOnly()
                    ? sprintf('#[Mutable] on %s contradicts its readonly class.', $subject)
                    : sprintf('#[Mutable] on %s contradicts its readonly modifier.', $subject),
                '#[Mutable] does not lift native readonly. Remove one of them.',
            );
        }

        foreach ($mutables as $mutable) {
            $error = self::reasonError('#[Mutable]', $subject, MutabilityAttributes::reasonStatus($mutable));
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    public static function reasonError(string $attribute, string $subject, ReasonStatus $status): ?IdentifierRuleError
    {
        $message = match ($status) {
            ReasonStatus::Valid => null,
            ReasonStatus::Missing => sprintf('%s on %s requires a reason.', $attribute, $subject),
            ReasonStatus::Blank => sprintf('%s on %s has an empty reason.', $attribute, $subject),
            ReasonStatus::Unresolved => sprintf('%s on %s must have a reason that resolves to a known string.', $attribute, $subject),
        };

        return $message === null
            ? null
            : self::error($message, sprintf("Explain why in a non-empty string: %s(reason: '...').", $attribute));
    }

    private static function error(string $message, ?string $tip): IdentifierRuleError
    {
        $builder = RuleErrorBuilder::message($message)->identifier(self::IDENTIFIER);

        return ($tip === null ? $builder : $builder->tip($tip))->build();
    }
}
