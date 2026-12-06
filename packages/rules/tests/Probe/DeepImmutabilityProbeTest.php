<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * P3 Probe 2: locks down @api Type::getInstanceProperty() vs ClassReflection::getNativeProperty()
 * template resolution, recursive/non-regular generics termination, mutual cycle visit-order
 * independence, intersections, and Closure/callable behavior.
 *
 * @extends RuleTestCase<DeepImmutabilityProbeRule>
 */
final class DeepImmutabilityProbeTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/../Fixtures/Probe/deep_immutability.php';
    private const string REVERSE_FIXTURE = __DIR__ . '/../Fixtures/Probe/deep_immutability_reverse.php';

    /** @var list<array{int, string}> */
    private const array EXPECTED = [
        [155, '$boxMutable type=Probe\\DeepImmutability\\Box<DateTime> prop=value stratA=DateTime stratB=T verdict=mutable(Probe\\DeepImmutability\\Box<DateTime>::$value->DateTime)'],
        [158, '$boxImmutable type=Probe\\DeepImmutability\\Box<DateTimeImmutable> prop=value stratA=DateTimeImmutable stratB=T verdict=immutable(-)'],
        [161, '$boxListMutable type=Probe\\DeepImmutability\\Box<list<DateTime>> prop=value stratA=list<DateTime> stratB=T verdict=mutable(Probe\\DeepImmutability\\Box<list<DateTime>>::$value->DateTime)'],
        [164, '$declaredBoxMutable type=Probe\\DeepImmutability\\DeclaredBox<DateTime> prop=value stratA=DateTime stratB=DateTime verdict=mutable(Probe\\DeepImmutability\\DeclaredBox<DateTime>::$value->DateTime)'],
        [167, '$privateBoxMutable type=Probe\\DeepImmutability\\PrivateBox<DateTime> prop=value stratA=DateTime stratB=T verdict=mutable(Probe\\DeepImmutability\\PrivateBox<DateTime>::$value->DateTime)'],
        [170, '$nestedMutable type=Probe\\DeepImmutability\\Outer<Probe\\DeepImmutability\\Box<DateTime>> prop=inner stratA=Probe\\DeepImmutability\\Box<DateTime> stratB=U verdict=mutable(Probe\\DeepImmutability\\Outer<Probe\\DeepImmutability\\Box<DateTime>>::$inner->Probe\\DeepImmutability\\Box<DateTime>::$value->DateTime)'],
        [173, '$nestedImmutable type=Probe\\DeepImmutability\\Outer<Probe\\DeepImmutability\\Box<DateTimeImmutable>> prop=inner stratA=Probe\\DeepImmutability\\Box<DateTimeImmutable> stratB=U verdict=immutable(-)'],
        [176, '$recursiveClean type=Probe\\DeepImmutability\\Node<int> prop=value stratA=int stratB=T verdict=immutable(-)'],
        [179, '$recursiveDirty type=Probe\\DeepImmutability\\Node<DateTime> prop=value stratA=DateTime stratB=T verdict=mutable(Probe\\DeepImmutability\\Node<DateTime>::$value->DateTime)'],
        [182, '$nonRegularClean type=Probe\\DeepImmutability\\Wrap<int> prop=value stratA=int stratB=T verdict=depth-cap(Probe\\DeepImmutability\\Wrap<int>::$next->Probe\\DeepImmutability\\Wrap<list<int>>::$next->Probe\\DeepImmutability\\Wrap<list<list<int>>>::$next->Probe\\DeepImmutability\\Wrap<list<list<list<int>>>>::$value->depth>6)'],
        [185, '$nonRegularDirty type=Probe\\DeepImmutability\\Wrap<DateTime> prop=value stratA=DateTime stratB=T verdict=mutable(Probe\\DeepImmutability\\Wrap<DateTime>::$value->DateTime)'],
        [187, '$cleanCycleA type=Probe\\DeepImmutability\\CleanA prop=b stratA=Probe\\DeepImmutability\\CleanB|null stratB=Probe\\DeepImmutability\\CleanB|null verdict=immutable(-)'],
        [189, '$dirtyCycleFromA type=Probe\\DeepImmutability\\DirtyA prop=b stratA=Probe\\DeepImmutability\\DirtyB|null stratB=Probe\\DeepImmutability\\DirtyB|null verdict=mutable(Probe\\DeepImmutability\\DirtyA::$b->Probe\\DeepImmutability\\DirtyB::$at->DateTime)'],
        [191, '$dirtyCycleFromB type=Probe\\DeepImmutability\\DirtyB prop=at stratA=DateTime stratB=DateTime verdict=mutable(Probe\\DeepImmutability\\DirtyB::$at->DateTime)'],
        [194, '$intersection type=Probe\\DeepImmutability\\InterA&Probe\\DeepImmutability\\InterB stratA=- stratB=- verdict=unknown(intersection:Probe\\DeepImmutability\\InterA&Probe\\DeepImmutability\\InterB)'],
        [196, '$closureProp type=Closure stratA=none stratB=none verdict=unknown(builtin:Closure)'],
        [199, '$callableProp type=callable stratA=- stratB=- verdict=unknown(callable)'],
    ];

    /** @var list<array{int, string}> */
    private const array EXPECTED_REVERSE = [
        [13, '$dirtyBFirst type=Probe\\DeepImmutability\\DirtyB prop=at stratA=DateTime stratB=DateTime verdict=mutable(Probe\\DeepImmutability\\DirtyB::$at->DateTime)'],
        [14, '$dirtyASecond type=Probe\\DeepImmutability\\DirtyA prop=b stratA=Probe\\DeepImmutability\\DirtyB|null stratB=Probe\\DeepImmutability\\DirtyB|null verdict=mutable(Probe\\DeepImmutability\\DirtyA::$b->Probe\\DeepImmutability\\DirtyB::$at->DateTime)'],
    ];

    protected function getRule(): Rule
    {
        return new DeepImmutabilityProbeRule();
    }

    public function testGenericsCyclesAndUnknowns(): void
    {
        $actual = array_map(
            static fn (Error $error): array => [(int) $error->getLine(), $error->getMessage()],
            $this->gatherAnalyserErrors([self::FIXTURE]),
        );
        $expected = self::EXPECTED;
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }

    public function testMutualCycleReverseOrder(): void
    {
        $actual = array_map(
            static fn (Error $error): array => [(int) $error->getLine(), $error->getMessage()],
            $this->gatherAnalyserErrors([self::REVERSE_FIXTURE]),
        );
        $expected = self::EXPECTED_REVERSE;
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }
}
