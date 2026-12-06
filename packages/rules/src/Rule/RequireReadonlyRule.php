<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.requireReadonly — instance properties in scope must be readonly
 * (native, or PHPDoc @readonly/@immutable without @phpstan-allow-private-mutation)
 * or carry #[Mutable].
 *
 * With $mutableMustBePrivate (on in presets/recommended.neon) a #[Mutable] property
 * must also be private (design §5.1): public/protected mutable storage can be written
 * from outside or by subclasses, which this package does not analyse. The read
 * visibility decides, so `public private(set)` is reported too.
 *
 * ClassPropertyNode is emitted once per declared property and once per promoted
 * constructor parameter, so promoted properties are reported exactly once.
 *
 * @implements Rule<ClassPropertyNode>
 */
final readonly class RequireReadonlyRule implements Rule
{
    public const string IDENTIFIER = 'functional.requireReadonly';

    public function __construct(
        private ScopeFilter $scopeFilter,
        private bool $mutableMustBePrivate = false,
    ) {}

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isStatic()) {
            // Static state is the responsibility of functional.mutableStaticState.
            return [];
        }

        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        // PHP 8.4 virtual properties (hooks that never touch $this->prop) have no
        // backing storage, so there is nothing to keep immutable. Backed hooked
        // properties cannot be readonly in PHP, so they need #[Mutable].
        if ($node->hasHooks() && $node->isVirtual()) {
            return [];
        }

        if ($node->isReadOnly() || $this->isReadOnlyByPhpDoc($node)) {
            return [];
        }

        $classReflection = $node->getClassReflection();
        $className = $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName();

        if ($this->hasMutableAttribute($node)) {
            if (!$this->mutableMustBePrivate || $node->isPrivate()) {
                return [];
            }

            return [
                RuleErrorBuilder::message(sprintf(
                    'Property %s::$%s is #[Mutable] and %s; mutable properties must be private.',
                    $className,
                    $node->getName(),
                    $node->isPublic() ? 'public' : 'protected',
                ))
                    ->identifier(self::IDENTIFIER)
                    ->tip('Make the property private and expose its value through methods.')
                    ->build(),
            ];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Property %s::$%s must be readonly or explicitly marked #[Mutable].',
                $className,
                $node->getName(),
            ))
                ->identifier(self::IDENTIFIER)
                ->tip('Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: \'...\')] if mutation is intentional.')
                ->build(),
        ];
    }

    private function isReadOnlyByPhpDoc(ClassPropertyNode $node): bool
    {
        if ($node->isReadOnlyByPhpDoc() && !$node->isAllowedPrivateMutation()) {
            return true;
        }

        // For promoted properties ClassPropertyNode::isReadOnlyByPhpDoc() reflects the
        // constructor's docblock (and class-level @immutable), not the parameter's own
        // @readonly tag. The property reflection resolves the parameter docblock.
        $classReflection = $node->getClassReflection();
        if (!$classReflection->hasNativeProperty($node->getName())) {
            return false;
        }
        $property = $classReflection->getNativeProperty($node->getName());

        return $property->isReadOnlyByPhpDoc() && !$property->isAllowedPrivateMutation();
    }

    private function hasMutableAttribute(ClassPropertyNode $node): bool
    {
        // ClassPropertyNode::getAttrGroups()/getOriginalNode() only exist since PHPStan 2.2/2.3;
        // the @api property reflection exposes resolved attributes since 2.1.18.
        $classReflection = $node->getClassReflection();
        if (!$classReflection->hasNativeProperty($node->getName())) {
            return false;
        }

        foreach ($classReflection->getNativeProperty($node->getName())->getAttributes() as $attribute) {
            // Names are resolved to FQCN, so `use ... as Alias` and FQCN usages compare equal.
            if (strcasecmp($attribute->getName(), Mutable::class) === 0) {
                return true;
            }
        }

        return false;
    }
}
