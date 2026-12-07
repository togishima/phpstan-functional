<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PHPStan\Reflection\ClassMemberAccessAnswerer;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;

/**
 * Deep, generic-aware immutability of a property's type for functional.deepImmutability
 * (ADR 0002, Narrowed-Go). Same policy as TypeMutabilityClassifier (denylist, configured
 * types, enums, the evidence rule for classes, unknown outcomes), with three differences:
 *
 * 1. Generic substitution: properties of a class reached through an object type are read
 *    with @api Type::hasProperty()/getProperty(), so `Box<DateTime>::$value` is `DateTime`
 *    (Type::hasInstanceProperty() does not exist on the 2.1.18 floor). The class under
 *    check is parametric: its own template types stand for `never` (checked at every
 *    specialization instead), unless the bound is itself known mutable (`T of DateTime`).
 * 2. Cycles: a class (keyed by ClassReflection::getCacheKey(), i.e. with its type
 *    arguments) that is already on the stack is assumed immutable (greatest fixpoint).
 *    Each result carries the lowest stack index it assumed; it is memoized only once the
 *    walk is back at that index (the root of its strongly connected part), so a result
 *    that relied on an unfinished assumption is never cached. A -> B(DateTime) -> A is
 *    therefore Mutable whichever class is analysed first.
 * 3. Termination of non-regular recursion (`Wrap<T> { ?Wrap<list<T>> $next }` makes a new
 *    key at every level): more than $maxDepth classes on the stack is Unknown. Capped
 *    results are never memoized. A memoized result also records the height of the walk
 *    below it (classes nested under it, itself included) and is reused only where that
 *    height fits under the cap, so a result computed within the cap is not reused past it:
 *    the outcome is the one of an unmemoized walk, whichever path reaches a class first.
 *
 * The memo lives for one analyseProperty() call only, so every result is a function of
 * (property, configuration) and does not depend on the order in which PHPStan analyses
 * files. Within one call shared subgraphs (diamonds) are walked once.
 */
final class DeepImmutabilityAnalyzer
{
    public const int DEFAULT_MAX_DEPTH = 16;

    private const int MAX_STEP_NESTING = 3;

    /** Assumption index of a result that never assumed anything. */
    private const int NO_ASSUMPTION = PHP_INT_MAX;

    /** Assumption index of a depth-capped result: never memoized. */
    private const int CAPPED = -1;

    /** @var list<ObjectType> */
    private readonly array $userImmutable;

    /** @var list<ObjectType> */
    private readonly array $mutable;

    /** @var list<ObjectType> */
    private readonly array $builtinImmutable;

    /** @var array<string, array{DeepMutability, int}> cache key => result and its height, for the current analyseProperty() call */
    private array $memo = [];

    /**
     * @param list<string> $mutableTypes same meaning as for TypeMutabilityClassifier
     * @param list<string> $immutableTypes same meaning as for TypeMutabilityClassifier
     * @param int $maxDepth classes on the stack before a type is given up as Unknown
     */
    public function __construct(
        array $mutableTypes = [],
        array $immutableTypes = [],
        private readonly int $maxDepth = self::DEFAULT_MAX_DEPTH,
    ) {
        if ($maxDepth < 1) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid functional.deepImmutabilityMaxDepth %d: expected a positive integer.',
                $maxDepth,
            ));
        }
        $this->userImmutable = TypeMutabilityClassifier::objectTypes($immutableTypes, 'functional.immutableTypes');
        $this->mutable = TypeMutabilityClassifier::objectTypes(
            [...TypeMutabilityClassifier::DEFAULT_MUTABLE, ...$mutableTypes],
            'functional.mutableTypes',
        );
        $this->builtinImmutable = TypeMutabilityClassifier::objectTypes(
            TypeMutabilityClassifier::DEFAULT_IMMUTABLE,
            'DEFAULT_IMMUTABLE',
        );
    }

    /**
     * Classifies the declared instance property $declaringClass::$propertyName as seen from
     * $declaringClass itself (its own template types parametric). The path starts with
     * the property.
     */
    public function analyseProperty(
        ClassReflection $declaringClass,
        string $propertyName,
        ClassMemberAccessAnswerer $scope,
    ): DeepMutability {
        $this->memo = [];
        try {
            $self = $this->parametricType($declaringClass);
            $selfClass = $self->getObjectClassReflections()[0] ?? $declaringClass;
            $type = self::propertyType($self, $declaringClass, $propertyName, $scope);
            [$result] = $this->classifyType($type, $scope, [strtolower($selfClass->getCacheKey()) => 0]);

            return $result->via(sprintf('%s::$%s', self::className($declaringClass), $propertyName));
        } finally {
            $this->memo = [];
        }
    }

    /**
     * The class as an object type whose template types are `never` (parametric), or their
     * bound when the bound alone is known mutable.
     */
    private function parametricType(ClassReflection $class): Type
    {
        $templates = $class->getTemplateTypeMap()->getTypes();
        if ($templates === []) {
            return new ObjectType($class->getName());
        }

        $tags = $class->getTemplateTags();
        $arguments = [];
        foreach (array_keys($templates) as $name) {
            $bound = isset($tags[$name]) ? $tags[$name]->getBound() : new NeverType();
            [$boundResult] = $this->classifyType($bound, null, []);
            $arguments[] = $boundResult->kind === MutabilityKind::Mutable ? $bound : new NeverType();
        }
        $this->memo = [];

        return new GenericObjectType($class->getName(), $arguments);
    }

    /**
     * @param array<string, int> $stack cache key => stack index of classes being classified
     * @return array{DeepMutability, int, int} the result, the lowest stack index it assumed
     *     and the number of classes it walked nested below the stack (its height)
     */
    private function classifyType(Type $type, ?ClassMemberAccessAnswerer $scope, array $stack): array
    {
        if (self::isTriviallyImmutable($type)) {
            return [DeepMutability::immutable(), self::NO_ASSUMPTION, 0];
        }

        $branches = TypeUtils::flattenTypes($type);
        if (count($branches) === 1) {
            return $this->classifyBranch($type, $scope, $stack);
        }

        // Union semantics as Mutability::all(): the first mutable branch wins over the
        // first unknown one.
        $low = self::NO_ASSUMPTION;
        $height = 0;
        $unknown = null;
        foreach ($branches as $branch) {
            [$result, $assumed, $branchHeight] = $this->classifyBranch($branch, $scope, $stack);
            $low = min($low, $assumed);
            $height = max($height, $branchHeight);
            if ($result->kind === MutabilityKind::Mutable) {
                return [$result, $low, $height];
            }
            if ($result->kind === MutabilityKind::Unknown) {
                $unknown ??= $result;
            }
        }

        return [$unknown ?? DeepMutability::immutable(), $low, $height];
    }

    /**
     * @param array<string, int> $stack
     * @return array{DeepMutability, int, int}
     */
    private function classifyBranch(Type $type, ?ClassMemberAccessAnswerer $scope, array $stack): array
    {
        if (self::isTriviallyImmutable($type)) {
            return [DeepMutability::immutable(), self::NO_ASSUMPTION, 0];
        }

        if ($type->isArray()->yes()) {
            return $type->isIterableAtLeastOnce()->no()
                ? [DeepMutability::immutable(), self::NO_ASSUMPTION, 0]
                : $this->classifyType($type->getIterableValueType(), $scope, $stack);
        }

        foreach ($this->userImmutable as $immutable) {
            if ($immutable->isSuperTypeOf($type)->yes()) {
                return [DeepMutability::immutable(), self::NO_ASSUMPTION, 0];
            }
        }

        foreach ($this->mutable as $mutable) {
            if ($mutable->isSuperTypeOf($type)->yes()) {
                $described = $type->describe(VerbosityLevel::typeOnly());

                return [DeepMutability::mutable(strcasecmp($described, $mutable->getClassName()) === 0
                    ? sprintf('%s is a known mutable type', $mutable->getClassName())
                    : sprintf('%s is a %s, a known mutable type', $described, $mutable->getClassName())), self::NO_ASSUMPTION, 0];
            }
        }

        foreach ($this->builtinImmutable as $immutable) {
            if ($immutable->isSuperTypeOf($type)->yes()) {
                return [DeepMutability::immutable(), self::NO_ASSUMPTION, 0];
            }
        }

        if ($type->isEnum()->yes()) {
            return [DeepMutability::immutable(), self::NO_ASSUMPTION, 0];
        }

        $described = $type->describe(VerbosityLevel::typeOnly());
        if (!$type->isObject()->yes()) {
            return [DeepMutability::unknown(sprintf('%s may hold any object', $described)), self::NO_ASSUMPTION, 0];
        }

        $classes = $type->getObjectClassReflections();
        if (count($classes) === 1) {
            return $this->classifyClass($type, $classes[0], $scope, $stack);
        }

        return [DeepMutability::unknown($classes === []
            ? sprintf('%s is not a known class', $described)
            : sprintf('intersection %s cannot be classified', $described)), self::NO_ASSUMPTION, 0];
    }

    /**
     * @param array<string, int> $stack
     * @return array{DeepMutability, int, int}
     */
    private function classifyClass(Type $type, ClassReflection $class, ?ClassMemberAccessAnswerer $scope, array $stack): array
    {
        $key = strtolower($class->getCacheKey());
        // The stack first: a class re-walked because its memo entry did not fit the budget
        // is both on the stack and memoized, and must be an assumption like any other.
        if (isset($stack[$key])) {
            return [DeepMutability::immutable(), $stack[$key], 0];
        }

        $index = count($stack);
        if (isset($this->memo[$key]) && $index + $this->memo[$key][1] <= $this->maxDepth) {
            // The walk that produced the entry fits under the cap from here too.
            return [$this->memo[$key][0], self::NO_ASSUMPTION, $this->memo[$key][1]];
        }
        if ($index >= $this->maxDepth) {
            return [DeepMutability::unknown(sprintf(
                'the object graph is nested deeper than %d classes at %s (non-regular recursion?)',
                $this->maxDepth,
                $class->getDisplayName(false),
            )), self::CAPPED, 1];
        }

        [$result, $low, $below] = $this->classifyClassUncached($type, $class, $scope, [...$stack, $key => $index]);
        $height = $below + 1;
        if ($low >= $index) {
            // Every assumption this result made was about this class itself: it is final.
            $this->memo[$key] = [$result, $height];

            return [$result, self::NO_ASSUMPTION, $height];
        }

        return [$result, $low, $height];
    }

    /**
     * @param array<string, int> $stack
     * @return array{DeepMutability, int, int}
     */
    private function classifyClassUncached(Type $type, ClassReflection $class, ?ClassMemberAccessAnswerer $scope, array $stack): array
    {
        $name = $class->getDisplayName(false);
        if ($class->isInterface() || $class->isAbstract() || $class->isTrait()) {
            return [DeepMutability::unknown(sprintf(
                '%s is %s; its implementations are not known',
                $name,
                $class->isInterface() ? 'an interface' : ($class->isTrait() ? 'a trait' : 'an abstract class'),
            )), self::NO_ASSUMPTION, 0];
        }

        $properties = TypeMutabilityClassifier::instanceProperties($class);
        foreach ($properties as [$declaringClass, $property]) {
            if (MutabilityAttributes::has($property->getAttributes(), MutabilityAttributes::MUTABLE)) {
                return [DeepMutability::mutable(sprintf(
                    '%s declares #[Mutable] property %s::$%s',
                    $name,
                    $declaringClass->getDisplayName(false),
                    $property->getName(),
                )), self::NO_ASSUMPTION, 0];
            }
        }

        if (!$class->isReadOnly()) {
            $reason = null;
            if ($class->isBuiltin()) {
                $reason = sprintf('built-in class %s has no known mutability', $name);
            } elseif (!$class->isFinalByKeyword()) {
                $reason = sprintf('%s is neither a readonly class nor final', $name);
            } elseif ($class->allowsDynamicProperties()) {
                $reason = sprintf('%s allows dynamic properties', $name);
            } else {
                foreach ($properties as [$declaringClass, $property]) {
                    if (!$property->isReadOnly()) {
                        $reason = sprintf(
                            '%s has non-readonly property %s::$%s',
                            $name,
                            $declaringClass->getDisplayName(false),
                            $property->getName(),
                        );
                        break;
                    }
                }
            }
            if ($reason !== null) {
                return [DeepMutability::unknown($reason), self::NO_ASSUMPTION, 0];
            }
        }

        $step = self::stepLabel($type, $class);
        $low = self::NO_ASSUMPTION;
        $height = 0;
        $unknown = null;
        foreach ($properties as [$declaringClass, $property]) {
            $propertyName = $property->getName();
            [$result, $assumed, $propertyHeight] = $this->classifyType(
                $scope === null ? $property->getReadableType() : self::propertyType($type, $declaringClass, $propertyName, $scope),
                $scope,
                $stack,
            );
            $low = min($low, $assumed);
            $height = max($height, $propertyHeight);
            $result = $result->via(sprintf('%s::$%s', $step, $propertyName));
            if ($result->kind === MutabilityKind::Mutable) {
                return [$result, $low, $height];
            }
            if ($result->kind === MutabilityKind::Unknown) {
                $unknown ??= $result;
            }
        }

        return [$unknown ?? DeepMutability::immutable(), $low, $height];
    }

    /**
     * The readable type of $declaringClass::$name read through $type, so template types are
     * substituted. Falls back to the declaration (template types unsubstituted) when the
     * object type resolves the name to another property (a private parent property
     * shadowed by a child one).
     */
    private static function propertyType(Type $type, ClassReflection $declaringClass, string $name, ClassMemberAccessAnswerer $scope): Type
    {
        if ($type->hasProperty($name)->yes()) {
            $property = $type->getProperty($name, $scope);
            if (strcasecmp($property->getDeclaringClass()->getName(), $declaringClass->getName()) === 0) {
                return $property->getReadableType();
            }
        }

        return $declaringClass->getNativeProperty($name)->getReadableType();
    }

    /**
     * The object type with its type arguments (`Box<DateTime>`), or the bare class name when
     * that is unreadable: the parametric placeholder of the class under check (`never`)
     * or a deeply nested non-regular expansion (`Wrap<list<list<...>>>`).
     */
    private static function stepLabel(Type $type, ClassReflection $class): string
    {
        $described = $type->describe(VerbosityLevel::typeOnly());

        return substr_count($described, '<') > self::MAX_STEP_NESTING || str_contains($described, '*NEVER*')
            ? self::className($class)
            : $described;
    }

    private static function className(ClassReflection $class): string
    {
        return $class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName(false);
    }

    private static function isTriviallyImmutable(Type $type): bool
    {
        return $type->isNull()->yes()
            || $type->isScalar()->yes()
            || $type->isVoid()->yes()
            || (new NeverType())->isSuperTypeOf($type)->yes();
    }
}
