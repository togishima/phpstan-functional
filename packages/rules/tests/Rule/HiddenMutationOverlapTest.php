<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Collector\ClosureParameterMutationCollector;
use PhpstanFunctional\Collector\ClosureStructureCollector;
use PhpstanFunctional\Collector\MutationCollector;
use PhpstanFunctional\Rule\ExplicitMutationForeachRule;
use PhpstanFunctional\Rule\ExplicitMutationRule;
use PhpstanFunctional\Rule\ExplicitMutationUnsetRule;
use PhpstanFunctional\Rule\HiddenMutationRule;
use PhpstanFunctional\Rule\ImmutableParameterClosureRule;
use PhpstanFunctional\Rule\ImmutableParameterRule;
use PhpstanFunctional\Rule\NoReferenceAssignRule;
use PhpstanFunctional\Rule\NoReferenceRule;
use PhpstanFunctional\Rule\NoSetterRule;
use PhpstanFunctional\Support\ExplicitMutationChecker;
use PhpstanFunctional\Support\ParameterMutationFinder;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * functional.hiddenMutation with the rules that own direct mutations enabled: the direct
 * write is reported at its own site by explicitMutation (`$this->prop`), immutableParameter
 * (`$param->m()`) or noReference, and hiddenMutation reports only callers and child-object
 * writes, so no line carries two of our diagnostics.
 *
 * @extends RuleTestCase<CompositeRule>
 */
final class HiddenMutationOverlapTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/HiddenMutation/';

    protected function getRule(): Rule
    {
        $checker = new ExplicitMutationChecker($this->scopeFilter());

        return new CompositeRule([
            new HiddenMutationRule(),
            new ExplicitMutationRule($checker),
            new ExplicitMutationUnsetRule($checker),
            new ExplicitMutationForeachRule($checker),
            new ImmutableParameterRule($this->scopeFilter(), $this->finder()),
            new ImmutableParameterClosureRule(),
            new NoReferenceRule($this->scopeFilter()),
            new NoReferenceAssignRule($this->scopeFilter()),
            new NoSetterRule($this->scopeFilter()),
        ]);
    }

    protected function getCollectors(): array
    {
        return [
            new MutationCollector($this->scopeFilter()),
            new ClosureStructureCollector($this->scopeFilter()),
            new ClosureParameterMutationCollector($this->scopeFilter(), $this->finder()),
        ];
    }

    public function testDirectMutationsAndCallersAreReportedByDifferentRules(): void
    {
        $files = array_map(
            static fn (string $f): string => self::FIXTURES . $f,
            ['local.php', 'Counter.php', 'Mid.php', 'Top.php', 'OutOfScope.php', 'UsesRelay.php'],
        );
        $byLine = [];
        foreach ($this->gatherAnalyserErrors($files) as $error) {
            $byLine[basename($error->getFile()) . ':' . $error->getLine()][(string) $error->getIdentifier()] = true;
        }

        $others = [];
        foreach ($byLine as $line => $identifiers) {
            if (isset($identifiers[HiddenMutationRule::IDENTIFIER]) && count($identifiers) > 1) {
                $others[] = $line;
            }
            if (!isset($identifiers[HiddenMutationRule::IDENTIFIER])) {
                $others[] = $line . ' ' . implode(',', array_keys($identifiers));
            }
        }
        sort($others);

        // The direct mutations themselves, each owned by exactly one other rule.
        self::assertSame([
            'Counter.php:30 functional.explicitMutation',
            'local.php:103 functional.explicitMutation',
            'local.php:188 functional.immutableParameter',
            'local.php:208 functional.explicitMutation',
        ], $others);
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
