<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * P3 Probe 1: locks down what PHPStan @api Scope::hasVariableType(),
 * isInFirstLevelStatement(), and isInAnonymousFunction() report at local-variable
 * write nodes across straight-line code, if/else, try/catch, loops, parameters,
 * closures, and arrow functions.
 *
 * @extends RuleTestCase<ReassignmentScopeProbeRule>
 */
final class ReassignmentScopeProbeTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/../Fixtures/Probe/reassignment.php';

    /** @var list<array{int, string}> */
    private const array EXPECTED = [
        [14, 'Assign var=$a has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [15, 'Assign var=$a has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [16, 'AssignOp\\Plus var=$a has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [17, 'Assign var=$b has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [18, 'AssignOp\\Coalesce var=$b has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [19, 'PreInc var=$a has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [20, 'PostDec var=$a has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [22, 'Assign var=$arr has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [23, 'Assign(dim) var=$arr has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [24, 'Assign(dim) var=$arr has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [25, 'Unset_ var=$arr has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [27, 'Assign var=$x has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [27, 'Assign var=$y has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [28, 'Assign var=$x has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [28, 'Assign var=$z has=no firstLevel=yes closure=no in=Probe\\Reassignment\\straightLine'],
        [34, 'Assign var=$v has=no firstLevel=yes closure=no in=Probe\\Reassignment\\ifElseSplit'],
        [36, 'Assign var=$v has=no firstLevel=yes closure=no in=Probe\\Reassignment\\ifElseSplit'],
        [45, 'Assign var=$v has=no firstLevel=yes closure=no in=Probe\\Reassignment\\partialIfOverwrite'],
        [47, 'Assign var=$v has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\partialIfOverwrite'],
        [55, 'Assign var=$v has=no firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchSplit'],
        [57, 'Assign var=$v has=no firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchSplit'],
        [65, 'Assign var=$a has=no firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchPreInitAndInTry'],
        [69, 'Assign var=$a has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchPreInitAndInTry'],
        [73, 'Assign var=$b has=no firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchPreInitAndInTry'],
        [76, 'Assign var=$b has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\tryCatchPreInitAndInTry'],
        [88, 'Assign var=$i has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [88, 'PostInc var=$i has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [89, 'Assign var=$tmpFor has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [92, 'Assign var=$n has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [94, 'Assign var=$tmpWhile has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [95, 'PostInc var=$n has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [98, 'Assign var=$acc has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [99, 'ForeachVal var=$x has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [100, 'Assign var=$tmpForeach has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [101, 'AssignOp\\Plus var=$acc has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [104, 'Assign var=$outer has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [105, 'ForeachVal var=$outer has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [106, 'Assign var=$_ has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [109, 'Assign var=$sum has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [110, 'ForeachVal var=$p1 has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [110, 'ForeachVal var=$p2 has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [111, 'AssignOp\\Plus var=$sum has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loops'],
        [123, 'Assign var=$maybeBefore has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [126, 'Assign var=$total has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [127, 'ForeachVal var=$x has=no firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [128, 'Assign var=$maybeBefore has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [129, 'Assign var=$twiceInLoop has=maybe firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [130, 'Assign var=$twiceInLoop has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [131, 'AssignOp\\Plus var=$total has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\loopEdgeCases'],
        [139, 'Assign var=$p has=yes firstLevel=yes closure=no in=Probe\\Reassignment\\paramReassign'],
        [146, 'Assign var=$captured has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
        [147, 'Assign var=$notCaptured has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
        [149, 'Assign var=$c1 has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
        [150, 'Assign var=$local has=no firstLevel=yes closure=yes in=Probe\\Reassignment\\closures'],
        [151, 'Assign var=$local has=yes firstLevel=yes closure=yes in=Probe\\Reassignment\\closures'],
        [152, 'Assign var=$cp has=yes firstLevel=yes closure=yes in=Probe\\Reassignment\\closures'],
        [157, 'Assign var=$c2 has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
        [158, 'Assign var=$captured has=yes firstLevel=yes closure=yes in=Probe\\Reassignment\\closures'],
        [163, 'Assign var=$c3 has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
        [164, 'Assign var=$notCaptured has=no firstLevel=yes closure=yes in=Probe\\Reassignment\\closures'],
        [169, 'Assign var=$ap has=yes firstLevel=no closure=yes in=Probe\\Reassignment\\closures'],
        [169, 'Assign var=$captured has=yes firstLevel=no closure=yes in=Probe\\Reassignment\\closures'],
        [169, 'Assign var=$fn has=no firstLevel=yes closure=no in=Probe\\Reassignment\\closures'],
    ];

    protected function getRule(): Rule
    {
        return new ReassignmentScopeProbeRule();
    }

    public function testReassignmentScope(): void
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
}
