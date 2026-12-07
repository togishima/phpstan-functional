<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;
use PhpstanFunctional\Support\DeepImmutabilityAnalyzer;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\MutabilityKind;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Support\TypeMutabilityClassifier;

/**
 * functional.deepImmutability (experimental, P3) — a class that claims immutability must
 * be immutable through its whole object graph, including generic type arguments
 * (`readonly class Order { Box<DateTime> $box }` is reported with the path
 * `Order::$box -> Box<DateTime>::$value`).
 *
 * Claim: a native readonly class, or a final class whose instance properties are all
 * native readonly. Every declared (incl. promoted) instance property of such a class is
 * analysed with DeepImmutabilityAnalyzer. Mutable and Unknown are both reported: an
 * unproven claim is a finding of this rule, there is no fail-open switch.
 *
 * Boundary with functional.noMutablePropertyType: a property that rule reports (it is
 * enabled and its shallow classification is Mutable, or Unknown with reportUnknownTypes)
 * is skipped here, so the two rules never report the same property.
 *
 * Exempt: #[Mutable] properties, static properties, virtual hooked properties.
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class DeepImmutabilityRule implements Rule
{
    public const string IDENTIFIER = 'functional.deepImmutability';

    public function __construct(
        private ScopeFilter $scopeFilter,
        private DeepImmutabilityAnalyzer $analyzer,
        private TypeMutabilityClassifier $classifier,
        private bool $noMutablePropertyTypeEnabled = false,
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

        $class = $node->getClassReflection();
        if (!$class->hasNativeProperty($node->getName()) || !self::claimsImmutability($class)) {
            return [];
        }
        $property = $class->getNativeProperty($node->getName());
        if (MutabilityAttributes::has($property->getAttributes(), MutabilityAttributes::MUTABLE)
            || $this->reportedByNoMutablePropertyType($property->getReadableType())
        ) {
            return [];
        }

        $result = $this->analyzer->analyseProperty($class, $node->getName(), $scope);
        if ($result->kind === MutabilityKind::Immutable) {
            return [];
        }

        $className = $class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName(false);
        $subject = sprintf('Property %s::$%s', $className, $node->getName());
        $path = implode(' -> ', self::shortenPath($result->path));

        if ($result->kind === MutabilityKind::Mutable) {
            return [
                RuleErrorBuilder::message(sprintf(
                    '%s breaks the deep immutability of %s: %s (path: %s).',
                    $subject,
                    $className,
                    $result->reason,
                    $path,
                ))
                    ->identifier(self::IDENTIFIER)
                    ->tip("Use immutable types all the way down (e.g. Box<DateTimeImmutable>), or mark the property #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if holding mutable state is intentional.")
                    ->build(),
            ];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s cannot be shown to be deeply immutable: %s (path: %s).',
                $subject,
                $result->reason,
                $path,
            ))
                ->identifier(self::IDENTIFIER)
                ->tip('Use readonly classes (or final classes with only readonly properties) all the way down, list the type in functional.immutableTypes, or mark the property #[Mutable(reason: \'...\')].')
                ->build(),
        ];
    }

    /** A native readonly class, or a final class whose instance properties are all native readonly. */
    private static function claimsImmutability(ClassReflection $class): bool
    {
        if ($class->isReadOnly()) {
            return true;
        }
        if (!$class->isFinalByKeyword() || $class->isEnum() || $class->allowsDynamicProperties()) {
            return false;
        }
        foreach (TypeMutabilityClassifier::instanceProperties($class) as [, $property]) {
            if (!$property->isReadOnly()) {
                return false;
            }
        }

        return true;
    }

    /** Mirrors NoMutablePropertyTypeRule's decision for the same (non-#[Mutable]) property. */
    private function reportedByNoMutablePropertyType(Type $type): bool
    {
        if (!$this->noMutablePropertyTypeEnabled) {
            return false;
        }
        $kind = $this->classifier->classify($type)->kind;

        return $kind === MutabilityKind::Mutable
            || ($kind === MutabilityKind::Unknown && $this->reportUnknownTypes);
    }

    /**
     * Long paths (non-regular recursion at the depth cap) keep their first three and last
     * two hops.
     *
     * @param list<string> $path
     * @return list<string>
     */
    private static function shortenPath(array $path): array
    {
        return count($path) <= 6
            ? $path
            : [...array_slice($path, 0, 3), '...', ...array_slice($path, -2)];
    }
}
