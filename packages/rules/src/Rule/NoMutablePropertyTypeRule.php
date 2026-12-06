<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\VerbosityLevel;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\MutabilityKind;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Support\TypeMutabilityClassifier;

/**
 * functional.noMutablePropertyType — instance properties (declared and promoted) whose
 * type can hold a known mutable object (design §6.1). `readonly DateTime $at` does not
 * stop `$this->at->modify()`, so native readonly does not exempt a property.
 *
 * The property's readable type (native or PHPDoc, e.g. `@var list<DateTime>`) is
 * classified by TypeMutabilityClassifier. Mutable is reported. Unknown is reported only
 * with $reportUnknownTypes (fail-open by default; on in presets/strict.neon).
 *
 * Exempt: #[Mutable] on the property (holding mutable state is then intentional),
 * static properties (functional.mutableStaticState) and virtual hooked properties
 * (no backing storage).
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class NoMutablePropertyTypeRule implements Rule
{
    public const string IDENTIFIER = 'functional.noMutablePropertyType';

    public function __construct(
        private ScopeFilter $scopeFilter,
        private TypeMutabilityClassifier $classifier,
        private bool $reportUnknownTypes = false,
    ) {}

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isStatic() || ($node->hasHooks() && $node->isVirtual())) {
            return [];
        }

        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $classReflection = $node->getClassReflection();
        if (!$classReflection->hasNativeProperty($node->getName())) {
            return [];
        }
        $property = $classReflection->getNativeProperty($node->getName());
        if (MutabilityAttributes::has($property->getAttributes(), MutabilityAttributes::MUTABLE)) {
            return [];
        }

        $type = $property->getReadableType();
        $result = $this->classifier->classify($type);
        if ($result->kind === MutabilityKind::Immutable
            || ($result->kind === MutabilityKind::Unknown && !$this->reportUnknownTypes)
        ) {
            return [];
        }

        $subject = sprintf(
            'Property %s::$%s of type %s',
            $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName(),
            $node->getName(),
            $type->describe(VerbosityLevel::value()),
        );

        if ($result->kind === MutabilityKind::Mutable) {
            return [
                RuleErrorBuilder::message(sprintf('%s holds mutable state: %s.', $subject, $result->reason))
                    ->identifier(self::IDENTIFIER)
                    ->tip("Use an immutable type (e.g. DateTimeImmutable instead of DateTime), or mark the property #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if holding mutable state is intentional.")
                    ->build(),
            ];
        }

        return [
            RuleErrorBuilder::message(sprintf('%s cannot be shown to be immutable: %s.', $subject, $result->reason))
                ->identifier(self::IDENTIFIER)
                ->tip('Use a readonly class (or a final class with only readonly properties), list the type in functional.immutableTypes, or mark the property #[Mutable(reason: \'...\')].')
                ->build(),
        ];
    }
}
