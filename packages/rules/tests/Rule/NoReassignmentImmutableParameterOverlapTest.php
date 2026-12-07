<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Collector\ClosureParameterMutationCollector;
use PhpstanFunctional\Collector\ClosureStructureCollector;
use PhpstanFunctional\Collector\LoopEntryCollector;
use PhpstanFunctional\Collector\PossibleReassignmentCollector;
use PhpstanFunctional\Rule\ImmutableParameterClosureRule;
use PhpstanFunctional\Rule\ImmutableParameterRule;
use PhpstanFunctional\Rule\NoReassignmentPossiblyAssignedRule;
use PhpstanFunctional\Rule\NoReassignmentRule;
use PhpstanFunctional\Support\ParameterMutationFinder;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\CompositeRule;
use PhpstanFunctional\Tests\Support\MarkerCheck;

/**
 * functional.noReassignment and functional.immutableParameter enabled together: each write
 * is reported by exactly one of them (writes through an object vs writes to the variable).
 *
 * @extends RuleTestCase<CompositeRule>
 */
final class NoReassignmentImmutableParameterOverlapTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/../Fixtures/NoReassignment/parameter-overlap.php';

    protected function getRule(): Rule
    {
        return new CompositeRule([
            new ImmutableParameterRule($this->scopeFilter(), $this->finder()),
            new ImmutableParameterClosureRule(),
            new NoReassignmentRule($this->scopeFilter()),
            new NoReassignmentPossiblyAssignedRule(),
        ]);
    }

    protected function getCollectors(): array
    {
        return [
            new ClosureStructureCollector($this->scopeFilter()),
            new ClosureParameterMutationCollector($this->scopeFilter(), $this->finder()),
            new PossibleReassignmentCollector($this->scopeFilter()),
            new LoopEntryCollector($this->scopeFilter()),
        ];
    }

    public function testEachWriteIsReportedByOneRule(): void
    {
        $actual = array_map(
            static fn (Error $error): array => [$error->getLine(), (string) $error->getIdentifier()],
            $this->gatherAnalyserErrors([self::FIXTURE]),
        );
        sort($actual);

        self::assertSame([
            [24, ImmutableParameterRule::IDENTIFIER],
            [25, ImmutableParameterRule::IDENTIFIER],
            [26, ImmutableParameterRule::IDENTIFIER],
            [27, NoReassignmentRule::IDENTIFIER],
            [28, NoReassignmentRule::IDENTIFIER],
            [29, ImmutableParameterRule::IDENTIFIER],
        ], $actual);

        $perLine = array_count_values(array_map(static fn (array $e): int => $e[0], $actual));
        ksort($perLine);
        self::assertSame(MarkerCheck::expectedCounts(self::FIXTURE), $perLine);
    }

    private function scopeFilter(): ScopeFilter
    {
        return new ScopeFilter(['App\Domain'], [], [], __DIR__);
    }

    private function finder(): ParameterMutationFinder
    {
        return new ParameterMutationFinder($this->createReflectionProvider());
    }
}
