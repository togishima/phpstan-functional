<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;

/**
 * Classifies a type as Immutable, Mutable or Unknown (design §6.1), using the PHPStan
 * Type API only (no comparison of type strings).
 *
 * Per type, in this order:
 * 1. null, scalars (incl. literal/class-string types) and never: Immutable.
 * 2. Unions (incl. nullable) are split; every branch must be Immutable. A Mutable branch
 *    makes the union Mutable, otherwise an Unknown branch makes it Unknown.
 * 3. Arrays, lists and array shapes: the element (value) types are classified the same
 *    way. Keys are always int|string. An empty array is Immutable.
 * 4. Objects, decided on `ObjectType::isSuperTypeOf()->yes()` so subclasses and
 *    implementations count:
 *    a. functional.immutableTypes (user) => Immutable (overrides everything below);
 *    b. functional.mutableTypes (user) + DEFAULT_MUTABLE => Mutable;
 *    c. DEFAULT_IMMUTABLE => Immutable;
 *    d. enums => Immutable;
 *    e. exactly one class => classifyClass(); intersections of several classes => Unknown.
 * 5. Everything else (mixed, object, iterable, callable, resource, unknown classes): Unknown.
 *
 * classifyClass() — the evidence rule. A class is Immutable only with evidence:
 * - it is not an interface/abstract class/trait (implementations are unknown) and does
 *   not declare (or inherit) a #[Mutable] instance property — such a class is Mutable;
 * - it is a native readonly class, OR it is final by keyword, does not allow dynamic
 *   properties, and every instance property in its hierarchy is native readonly.
 *   Built-in classes only qualify as native readonly classes: they keep state outside
 *   declared properties (e.g. Generator, SplObjectStorage), so "no declared mutable
 *   property" proves nothing for them;
 * - and the declared types of all its instance properties classify as Immutable
 *   (recursively, so `readonly class Event { DateTime $at }` is Mutable "via Event::$at").
 *   One structural level per class: only the class's own (incl. inherited) property
 *   declarations are inspected, and their types go through this same classifier.
 *
 * Cycles: a class that is already being classified further up is assumed Immutable
 * (greatest fixpoint), so `final readonly class Node { ?Node $next }` is Immutable.
 * Results are cached per class only when computed without such an assumption.
 *
 * Limits (documented in docs/rules/functional.noMutablePropertyType.md): generic type
 * arguments of objects are not inspected; template types are classified by their bound;
 * PHPDoc @readonly/@immutable is not evidence; property hooks fail the evidence rule.
 */
final class TypeMutabilityClassifier
{
    /**
     * Known mutable stdlib classes. Each has public mutators or writable public state:
     * - DateTime: modify()/setDate()/setTime()/add()/sub()/setTimezone()...;
     * - DateInterval: writable public properties (y, m, d, invert, ...);
     * - ArrayObject, ArrayIterator, SplFixedArray, SplObjectStorage, WeakMap:
     *   offsetSet()/offsetUnset()/attach()/exchangeArray()...;
     * - SplDoublyLinkedList (SplStack, SplQueue), SplHeap (SplMinHeap, SplMaxHeap),
     *   SplPriorityQueue: push()/pop()/insert()/extract()...;
     * - stdClass: dynamic public properties.
     */
    public const array DEFAULT_MUTABLE = [
        \DateTime::class,
        \DateInterval::class,
        \ArrayObject::class,
        \ArrayIterator::class,
        \SplDoublyLinkedList::class,
        \SplHeap::class,
        \SplPriorityQueue::class,
        \SplFixedArray::class,
        \SplObjectStorage::class,
        \WeakMap::class,
        \stdClass::class,
    ];

    /** Built-in classes without mutators that the evidence rule cannot prove (not readonly classes). */
    public const array DEFAULT_IMMUTABLE = [
        \DateTimeImmutable::class,
        \DateTimeZone::class,
    ];

    /** @var list<ObjectType> */
    private readonly array $userImmutable;

    /** @var list<ObjectType> */
    private readonly array $mutable;

    /** @var list<ObjectType> */
    private readonly array $builtinImmutable;

    /** @var array<string, Mutability> lower-cased class name => result */
    private array $classCache = [];

    /**
     * @param list<string> $mutableTypes additional mutable classes/interfaces (FQCN)
     * @param list<string> $immutableTypes classes/interfaces treated as immutable (FQCN); wins over every other rule
     */
    public function __construct(array $mutableTypes = [], array $immutableTypes = [])
    {
        $this->userImmutable = self::objectTypes($immutableTypes, 'functional.immutableTypes');
        $this->mutable = self::objectTypes([...self::DEFAULT_MUTABLE, ...$mutableTypes], 'functional.mutableTypes');
        $this->builtinImmutable = self::objectTypes(self::DEFAULT_IMMUTABLE, 'DEFAULT_IMMUTABLE');
    }

    public function classify(Type $type): Mutability
    {
        return $this->classifyType($type, []);
    }

    /**
     * @param array<string, true> $visiting lower-cased names of classes being classified
     */
    private function classifyType(Type $type, array $visiting): Mutability
    {
        if (self::isTriviallyImmutable($type)) {
            return Mutability::immutable();
        }

        $branches = TypeUtils::flattenTypes($type);
        if (count($branches) > 1) {
            return Mutability::all(array_values(array_map(
                fn (Type $branch): Mutability => $this->classifyBranch($branch, $visiting),
                $branches,
            )));
        }

        return $this->classifyBranch($type, $visiting);
    }

    /**
     * @param array<string, true> $visiting
     */
    private function classifyBranch(Type $type, array $visiting): Mutability
    {
        if (self::isTriviallyImmutable($type)) {
            return Mutability::immutable();
        }

        if ($type->isArray()->yes()) {
            return $type->isIterableAtLeastOnce()->no()
                ? Mutability::immutable()
                : $this->classifyType($type->getIterableValueType(), $visiting);
        }

        foreach ($this->userImmutable as $immutable) {
            if ($immutable->isSuperTypeOf($type)->yes()) {
                return Mutability::immutable();
            }
        }

        foreach ($this->mutable as $mutable) {
            if ($mutable->isSuperTypeOf($type)->yes()) {
                $described = $type->describe(VerbosityLevel::typeOnly());

                return Mutability::mutable(strcasecmp($described, $mutable->getClassName()) === 0
                    ? sprintf('%s is a known mutable type', $mutable->getClassName())
                    : sprintf('%s is a %s, a known mutable type', $described, $mutable->getClassName()));
            }
        }

        foreach ($this->builtinImmutable as $immutable) {
            if ($immutable->isSuperTypeOf($type)->yes()) {
                return Mutability::immutable();
            }
        }

        if ($type->isEnum()->yes()) {
            return Mutability::immutable();
        }

        $described = $type->describe(VerbosityLevel::typeOnly());
        if (!$type->isObject()->yes()) {
            return Mutability::unknown(sprintf('%s may hold any object', $described));
        }

        $classes = $type->getObjectClassReflections();
        if (count($classes) === 1) {
            return $this->classifyClass($classes[0], $visiting);
        }

        return Mutability::unknown($classes === []
            ? sprintf('%s is not a known class', $described)
            : sprintf('intersection %s cannot be classified', $described));
    }

    /**
     * @param array<string, true> $visiting
     */
    private function classifyClass(ClassReflection $class, array $visiting): Mutability
    {
        $key = strtolower($class->getName());
        if (isset($this->classCache[$key])) {
            return $this->classCache[$key];
        }
        if (isset($visiting[$key])) {
            return Mutability::immutable();
        }

        $result = $this->classifyClassUncached($class, [...$visiting, $key => true]);
        if ($visiting === []) {
            $this->classCache[$key] = $result;
        }

        return $result;
    }

    /**
     * @param array<string, true> $visiting
     */
    private function classifyClassUncached(ClassReflection $class, array $visiting): Mutability
    {
        $name = $class->getDisplayName();
        if ($class->isInterface() || $class->isAbstract() || $class->isTrait()) {
            return Mutability::unknown(sprintf(
                '%s is %s; its implementations are not known',
                $name,
                $class->isInterface() ? 'an interface' : ($class->isTrait() ? 'a trait' : 'an abstract class'),
            ));
        }

        $properties = self::instanceProperties($class);
        foreach ($properties as [$declaringClass, $property]) {
            if (MutabilityAttributes::has($property->getAttributes(), MutabilityAttributes::MUTABLE)) {
                return Mutability::mutable(sprintf(
                    '%s declares #[Mutable] property %s::$%s',
                    $name,
                    $declaringClass->getDisplayName(),
                    $property->getName(),
                ));
            }
        }

        if (!$class->isReadOnly()) {
            if ($class->isBuiltin()) {
                return Mutability::unknown(sprintf('built-in class %s has no known mutability', $name));
            }
            if (!$class->isFinalByKeyword()) {
                return Mutability::unknown(sprintf('%s is neither a readonly class nor final', $name));
            }
            if ($class->allowsDynamicProperties()) {
                return Mutability::unknown(sprintf('%s allows dynamic properties', $name));
            }
            foreach ($properties as [$declaringClass, $property]) {
                if (!$property->isReadOnly()) {
                    return Mutability::unknown(sprintf(
                        '%s has non-readonly property %s::$%s',
                        $name,
                        $declaringClass->getDisplayName(),
                        $property->getName(),
                    ));
                }
            }
        }

        $parts = [];
        foreach ($properties as [$declaringClass, $property]) {
            $parts[] = $this->classifyType($property->getReadableType(), $visiting)
                ->via(sprintf('%s::$%s', $declaringClass->getDisplayName(), $property->getName()));
        }

        return Mutability::all($parts);
    }

    /**
     * Instance properties declared by the class and its parents (incl. private ones and
     * those from traits), each with its declaring class. Shared with DeepImmutabilityAnalyzer.
     *
     * @return list<array{ClassReflection, \PHPStan\Reflection\Php\PhpPropertyReflection}>
     */
    public static function instanceProperties(ClassReflection $class): array
    {
        $properties = [];
        for ($current = $class; $current !== null; $current = $current->getParentClass()) {
            foreach ($current->getNativeReflection()->getProperties() as $reflection) {
                if ($reflection->isStatic() || strcasecmp($reflection->getDeclaringClass()->getName(), $current->getName()) !== 0) {
                    continue;
                }
                $properties[] = [$current, $current->getNativeProperty($reflection->getName())];
            }
        }

        return $properties;
    }

    private static function isTriviallyImmutable(Type $type): bool
    {
        return $type->isNull()->yes()
            || $type->isScalar()->yes()
            || $type->isVoid()->yes()
            || (new NeverType())->isSuperTypeOf($type)->yes();
    }

    /**
     * Parses configured class names (functional.mutableTypes / immutableTypes). Shared with
     * DeepImmutabilityAnalyzer.
     *
     * @param list<string> $names
     * @return list<ObjectType>
     */
    public static function objectTypes(array $names, string $optionName): array
    {
        $types = [];
        foreach ($names as $name) {
            // NEON single quotes do not escape, so 'App\\Mutable' arrives with doubled
            // backslashes; class names never contain empty segments.
            $cleaned = trim((string) preg_replace('~\\\\+~', '\\', $name), " \t\n\r\0\x0B\\");
            if ($cleaned === '') {
                throw new \InvalidArgumentException(sprintf(
                    'Invalid %s entry %s: expected a class or interface name.',
                    $optionName,
                    var_export($name, true),
                ));
            }
            $types[] = new ObjectType($cleaned);
        }

        return $types;
    }
}
