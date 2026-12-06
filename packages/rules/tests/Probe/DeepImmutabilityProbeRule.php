<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\Php\PhpPropertyReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;

/**
 * P3 Probe 2 (test-only, not shipped): checks whether @api Type::getProperty()
 * and ClassReflection::getNativeProperty() resolve generic template property types,
 * nested generics, recursive/non-regular generics, mutual cycles, intersections, and
 * closures/callables using strictly @api PHPStan APIs.
 *
 * @implements Rule<ClassPropertyNode>
 */
final class DeepImmutabilityProbeRule implements Rule
{
    private const int MAX_DEPTH = 6;

    /** @var array<string, array{verdict: string, detail: string}> */
    private array $classCache = [];

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$scope->isInClass() || $scope->getNamespace() !== 'Probe\\DeepImmutability\\Holders') {
            return [];
        }

        $class = $scope->getClassReflection();
        $propName = $node->getName();
        $propType = $class->getNativeProperty($propName)->getReadableType();

        $strategySummary = $this->comparePropertyStrategies($propType, $scope);
        $walk = $this->classify($propType, $scope, [], 0);

        return [
            RuleErrorBuilder::message(sprintf(
                '$%s type=%s %s verdict=%s(%s)',
                $propName,
                $propType->describe(VerbosityLevel::typeOnly()),
                $strategySummary,
                $walk['verdict'],
                $walk['detail'],
            ))->identifier('probe.deep')->build(),
        ];
    }

    private function comparePropertyStrategies(Type $propType, Scope $scope): string
    {
        $classes = $propType->getObjectClassReflections();
        if (count($classes) !== 1) {
            return 'stratA=- stratB=-';
        }

        $firstProp = $this->firstDeclaredPropertyName($classes[0]);
        if ($firstProp === null) {
            return 'stratA=none stratB=none';
        }

        $stratA = $propType->hasProperty($firstProp)->yes()
            ? $propType->getProperty($firstProp, $scope)->getReadableType()->describe(VerbosityLevel::typeOnly())
            : 'no-instance-prop';

        $nativeProp = $classes[0]->getNativeProperty($firstProp);
        $stratB = $nativeProp->getReadableType()->describe(VerbosityLevel::typeOnly());

        return sprintf('prop=%s stratA=%s stratB=%s', $firstProp, $stratA, $stratB);
    }

    private function firstDeclaredPropertyName(ClassReflection $class): ?string
    {
        foreach ($class->getNativeReflection()->getProperties() as $reflection) {
            if (!$reflection->isStatic() && strcasecmp($reflection->getDeclaringClass()->getName(), $class->getName()) === 0) {
                return $reflection->getName();
            }
        }

        return null;
    }

    /**
     * @param array<string, true> $visiting
     * @return array{verdict: string, detail: string, dependsOnCycle: bool}
     */
    private function classify(Type $type, Scope $scope, array $visiting, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            return ['verdict' => 'depth-cap', 'detail' => 'depth>' . self::MAX_DEPTH, 'dependsOnCycle' => false];
        }

        if ($this->isTrivial($type)) {
            return ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => false];
        }

        $branches = TypeUtils::flattenTypes($type);
        if (count($branches) > 1) {
            $depends = false;
            $unknown = null;
            foreach ($branches as $branch) {
                $res = $this->classifyBranch($branch, $scope, $visiting, $depth);
                $depends = $depends || $res['dependsOnCycle'];
                if ($res['verdict'] === 'mutable' || $res['verdict'] === 'depth-cap') {
                    return [
                        'verdict' => $res['verdict'],
                        'detail' => $res['detail'],
                        'dependsOnCycle' => $depends,
                    ];
                }
                if ($res['verdict'] === 'unknown' && $unknown === null) {
                    $unknown = $res;
                }
            }

            if ($unknown !== null) {
                return ['verdict' => 'unknown', 'detail' => $unknown['detail'], 'dependsOnCycle' => $depends];
            }

            return ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => $depends];
        }

        return $this->classifyBranch($type, $scope, $visiting, $depth);
    }

    /**
     * @param array<string, true> $visiting
     * @return array{verdict: string, detail: string, dependsOnCycle: bool}
     */
    private function classifyBranch(Type $type, Scope $scope, array $visiting, int $depth): array
    {
        if ($this->isTrivial($type)) {
            return ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => false];
        }

        if ($type->isArray()->yes()) {
            if ($type->isIterableAtLeastOnce()->no()) {
                return ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => false];
            }

            return $this->classify($type->getIterableValueType(), $scope, $visiting, $depth + 1);
        }

        if ((new ObjectType(\DateTime::class))->isSuperTypeOf($type)->yes()) {
            return ['verdict' => 'mutable', 'detail' => 'DateTime', 'dependsOnCycle' => false];
        }

        if ((new ObjectType(\DateTimeImmutable::class))->isSuperTypeOf($type)->yes()) {
            return ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => false];
        }

        if (!$type->isObject()->yes()) {
            return [
                'verdict' => 'unknown',
                'detail' => $type->describe(VerbosityLevel::typeOnly()),
                'dependsOnCycle' => false,
            ];
        }

        $classes = $type->getObjectClassReflections();
        if (count($classes) !== 1) {
            return [
                'verdict' => 'unknown',
                'detail' => $classes === [] ? 'unresolvable-object' : 'intersection:' . $type->describe(VerbosityLevel::typeOnly()),
                'dependsOnCycle' => false,
            ];
        }

        return $this->classifyClass($type, $classes[0], $scope, $visiting, $depth);
    }

    /**
     * @param array<string, true> $visiting
     * @return array{verdict: string, detail: string, dependsOnCycle: bool}
     */
    private function classifyClass(Type $objectType, ClassReflection $class, Scope $scope, array $visiting, int $depth): array
    {
        $key = strtolower($class->getCacheKey());
        if (isset($this->classCache[$key])) {
            return [
                'verdict' => $this->classCache[$key]['verdict'],
                'detail' => $this->classCache[$key]['detail'],
                'dependsOnCycle' => false,
            ];
        }

        if (isset($visiting[$key])) {
            return ['verdict' => 'immutable', 'detail' => 'cycle', 'dependsOnCycle' => true];
        }

        $name = $class->getDisplayName();
        if ($class->isBuiltin()) {
            return ['verdict' => 'unknown', 'detail' => 'builtin:' . $name, 'dependsOnCycle' => false];
        }

        $nextVisiting = [...$visiting, $key => true];
        $dependsOnCycle = false;
        $unknown = null;

        foreach ($this->instanceProperties($class) as [$declaring, $prop]) {
            $propName = $prop->getName();
            $memberType = ($declaring->getName() === $class->getName() && $objectType->hasProperty($propName)->yes())
                ? $objectType->getProperty($propName, $scope)->getReadableType()
                : $prop->getReadableType();

            $res = $this->classify($memberType, $scope, $nextVisiting, $depth + 1);
            $dependsOnCycle = $dependsOnCycle || $res['dependsOnCycle'];

            if ($res['verdict'] === 'mutable' || $res['verdict'] === 'depth-cap') {
                $out = [
                    'verdict' => $res['verdict'],
                    'detail' => $declaring->getDisplayName() . '::$' . $propName . '->' . $res['detail'],
                    'dependsOnCycle' => $dependsOnCycle,
                ];
                if (!$dependsOnCycle) {
                    $this->classCache[$key] = ['verdict' => $out['verdict'], 'detail' => $out['detail']];
                }

                return $out;
            }

            if ($res['verdict'] === 'unknown' && $unknown === null) {
                $unknown = $declaring->getDisplayName() . '::$' . $propName . '->' . $res['detail'];
            }
        }

        $result = $unknown !== null
            ? ['verdict' => 'unknown', 'detail' => $unknown, 'dependsOnCycle' => $dependsOnCycle]
            : ['verdict' => 'immutable', 'detail' => '-', 'dependsOnCycle' => $dependsOnCycle];

        if (!$dependsOnCycle) {
            $this->classCache[$key] = ['verdict' => $result['verdict'], 'detail' => $result['detail']];
        }

        return $result;
    }

    /**
     * @return list<array{ClassReflection, PhpPropertyReflection}>
     */
    private function instanceProperties(ClassReflection $class): array
    {
        $props = [];
        for ($current = $class; $current !== null; $current = $current->getParentClass()) {
            foreach ($current->getNativeReflection()->getProperties() as $reflection) {
                if ($reflection->isStatic() || strcasecmp($reflection->getDeclaringClass()->getName(), $current->getName()) !== 0) {
                    continue;
                }
                $props[] = [$current, $current->getNativeProperty($reflection->getName())];
            }
        }

        return $props;
    }

    private function isTrivial(Type $type): bool
    {
        return $type->isNull()->yes()
            || $type->isScalar()->yes()
            || $type->isVoid()->yes()
            || (new NeverType())->isSuperTypeOf($type)->yes();
    }
}
