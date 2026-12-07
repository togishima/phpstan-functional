<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Collector\LoopEntryCollector;
use PhpstanFunctional\Collector\PossibleReassignmentCollector;
use PhpstanFunctional\Rule\NoReassignmentPossiblyAssignedRule;
use PhpstanFunctional\Rule\NoReassignmentRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class NoReassignmentRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/NoReassignment/';
    private const string NS = 'App\Domain\NoReassignment\\';

    protected function getRule(): Rule
    {
        return new CompositeRule([
            new NoReassignmentRule($this->scopeFilter()),
            new NoReassignmentPossiblyAssignedRule(),
        ]);
    }

    protected function getCollectors(): array
    {
        return [
            new PossibleReassignmentCollector($this->scopeFilter()),
            new LoopEntryCollector($this->scopeFilter()),
        ];
    }

    /**
     * The plan's acceptance list (logs/p3-neon-plan.md, Unit P3-2): every reported form,
     * split initialization, loops, closures, foreach targets, suppression and the
     * documented fail-open / not-analysed cases (which must stay silent).
     */
    public function testReassignments(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'reassignment.php', NoReassignmentRule::IDENTIFIER, [
            // straight line
            [16, 'Assignment to $a in straightLine() reassigns variable $a.'],
            [17, 'Compound assignment to $a in straightLine() reassigns variable $a.'],
            [19, 'Compound assignment to $b in straightLine() reassigns variable $b.'],
            [20, 'Increment of $a in straightLine() reassigns variable $a.'],
            [21, 'Decrement of $a in straightLine() reassigns variable $a.'],
            [23, 'Compound assignment to $c in straightLine() reassigns variable $c.'],
            [26, 'Assignment to $arr[] in straightLine() reassigns variable $arr.'],
            [27, 'Assignment to $arr[...] in straightLine() reassigns variable $arr.'],
            [28, 'Assignment to $arr[...][...] in straightLine() reassigns variable $arr.'],
            [29, 'unset($arr[...]) in straightLine() reassigns variable $arr.'],
            [30, 'Increment of $arr[...] in straightLine() reassigns variable $arr.'],
            [33, 'Assignment to $x in straightLine() reassigns variable $x.'],
            [34, 'Assignment to $a in straightLine() reassigns variable $a.'],
            [37, 'unset($gone) in straightLine() reassigns variable $gone.'],
            // parameters (writes through objects belong to functional.immutableParameter)
            [51, 'Assignment to $p in parameters() reassigns parameter $p.'],
            [52, 'Assignment to $xs[] in parameters() reassigns parameter $xs.'],
            [53, 'unset($map[...]) in parameters() reassigns parameter $map.'],
            [66, 'Compound assignment to $n in Box::method() reassigns parameter $n.'],
            // partial if, try/catch overwrites
            [94, 'Assignment to $v in partialIfOverwrite() reassigns variable $v, which may already be assigned on another path.'],
            [116, 'Assignment to $a in tryCatchOverwrite() reassigns variable $a.'],
            [123, 'Assignment to $b in tryCatchOverwrite() reassigns variable $b.'],
            // loop-carried
            [138, 'Compound assignment to $acc in loops() reassigns variable $acc.'],
            [144, 'Increment of $n in loops() reassigns variable $n.'],
            [151, 'Increment of $i in loops() reassigns variable $i.'],
            [160, 'Compound assignment to $rowTotal in loops() reassigns variable $rowTotal.'],
            [162, 'Assignment to $sum in loops() reassigns variable $sum.'],
            [167, 'Assignment to $twice in loops() reassigns variable $twice.'],
            [174, 'Assignment to $maybeBefore in loops() reassigns variable $maybeBefore, which may already be assigned on another path.'],
            // foreach targets
            [204, 'foreach target $outer in foreachTargets() reassigns variable $outer.'],
            [209, 'foreach target $key in foreachTargets() reassigns variable $key.'],
            [214, 'foreach target $p1 in foreachTargets() reassigns variable $p1.'],
            [226, 'foreach target $item in foreachTargets() reassigns variable $item, which may already be assigned on another path.'],
            // closures and arrow functions
            [246, 'Assignment to $local in a closure in closures() reassigns variable $local.'],
            [252, 'Assignment to $cp in a closure in closures() reassigns parameter $cp.'],
            [258, 'Assignment to $captured in a closure in closures() reassigns variable $captured.'],
            [269, 'Assignment to $ap in a closure in closures() reassigns parameter $ap.'],
            [269, 'Assignment to $param in a closure in closures() reassigns variable $param.'],
            // static/global variables after their declaration; #[Mutable] does not exempt
            [310, 'Increment of $calls in staticAndGlobal() reassigns variable $calls.'],
            [312, 'Assignment to $config in staticAndGlobal() reassigns variable $config.'],
            [320, 'Assignment to $xs[] in mutableParameter() reassigns parameter $xs.'],
            // after extract() only certain reassignments are reported (maybe is fail-open)
            [346, 'Assignment to $known in afterExtract() reassigns variable $known.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', NoReassignmentRule::IDENTIFIER, []);
    }

    public function testErrorsCarryTips(): void
    {
        $errors = $this->gatherAnalyserErrors([self::FIXTURES . 'reassignment.php']);
        self::assertNotSame([], $errors);
        foreach ($errors as $error) {
            self::assertSame(NoReassignmentRule::TIP, $error->getTip(), $error->getMessage());
        }
    }

    private function scopeFilter(): ScopeFilter
    {
        return new ScopeFilter(['App\Domain'], [], [], __DIR__);
    }
}
