<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * P0 probe: locks down which nodes PHPStan dispatches for property writes (design §5.2)
 * and how traits, closures and PHP 8.4 property hooks are presented to rules.
 * If a PHPStan upgrade changes any of this, these tests fail and ADR 0001 must be revisited.
 *
 * Facts encoded below (PHPStan 2.4.0, see docs/adr/0001-p0-feasibility.md):
 * - Every §5.2 write form reaches rules as a plain php-parser node (Assign, AssignOp\*,
 *   PreInc/PostInc/PreDec/PostDec, Stmt\Unset_), whose `var` unwraps to the root
 *   `$this->prop` PropertyFetch. Destructuring is one Assign whose var is a List_.
 * - `$ref = &$this->count` is an AssignRef whose *var* is $ref: it is not a property write
 *   (the alias is §5.4 noReference territory).
 * - Inside closures and arrow functions, Scope::getFunctionName() still returns the
 *   enclosing method; only Scope::isInAnonymousFunction() distinguishes them.
 * - Trait members are analysed once per using class, with the using class as class
 *   reflection and Scope::isInTrait() = true; ClassPropertyNode::isDeclaredInTrait() = true.
 * - #[Mutates] on the enclosing method is readable via Scope::getFunction()->getAttributes(),
 *   and inside both closures and arrow functions getFunction() still returns that method
 *   (see annotated()).
 * - Property hook bodies are analysed with Scope::getFunctionName() = '$prop::set' etc.,
 *   and Scope::getFunction() is a PhpMethodFromParserNodeReflection with isPropertyHook().
 *
 * @extends RuleTestCase<WriteNodeProbeRule>
 */
final class WriteNodeProbeTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/Probe/';

    private const array EXPECTED_WRITES = [
        [9, 'ClassPropertyNode target=$this->prop in=Probe\\Child::- closure=no trait=-'],
        [14, 'ClassPropertyNode target=$this->count in=Probe\\Writes::- closure=no trait=-'],
        [16, 'ClassPropertyNode target=$this->items in=Probe\\Writes::- closure=no trait=-'],
        [17, 'ClassPropertyNode target=$this->maybe in=Probe\\Writes::- closure=no trait=-'],
        [18, 'ClassPropertyNode target=$this->x in=Probe\\Writes::- closure=no trait=-'],
        [19, 'ClassPropertyNode target=$this->y in=Probe\\Writes::- closure=no trait=-'],
        [20, 'ClassPropertyNode target=$this->child in=Probe\\Writes::- closure=no trait=-'],
        [24, 'Assign target=$this->child in=Probe\\Writes::__construct closure=no trait=-'],
        [30, 'Assign target=$this->count in=Probe\\Writes::all closure=no trait=-'],
        [31, 'AssignOp\\Plus target=$this->count in=Probe\\Writes::all closure=no trait=-'],
        [32, 'PreInc target=$this->count in=Probe\\Writes::all closure=no trait=-'],
        [33, 'PostDec target=$this->count in=Probe\\Writes::all closure=no trait=-'],
        [34, 'Assign target=$this->items in=Probe\\Writes::all closure=no trait=-'],
        [35, 'Assign target=$this->items in=Probe\\Writes::all closure=no trait=-'],
        [36, 'Unset_ target=$this->items in=Probe\\Writes::all closure=no trait=-'],
        [37, 'Assign target=$this->x,$this->y in=Probe\\Writes::all closure=no trait=-'],
        [38, 'AssignOp\\Coalesce target=$this->maybe in=Probe\\Writes::all closure=no trait=-'],
        [39, 'Assign target=$this->{dynamic} in=Probe\\Writes::all closure=no trait=-'],
        [40, 'Assign target=nested in=Probe\\Writes::all closure=no trait=-'],
        [41, 'AssignRef target=other in=Probe\\Writes::all closure=no trait=-'],
        [42, 'Assign target=other in=Probe\\Writes::all closure=no trait=-'],
        [47, 'Assign target=other in=Probe\\Writes::closures closure=no trait=-'],
        [48, 'Assign target=$this->count in=Probe\\Writes::closures closure=yes trait=-'],
        [50, 'Assign target=other in=Probe\\Writes::closures closure=no trait=-'],
        [50, 'PostInc target=$this->count in=Probe\\Writes::closures closure=yes trait=-'],
        // #[Mutates] is visible via Scope::getFunction()->getAttributes() ...
        [56, 'Assign target=$this->count in=Probe\\Writes::annotated closure=no trait=- function-has-Mutates'],
        [57, 'Assign target=other in=Probe\\Writes::annotated closure=no trait=- function-has-Mutates'],
        // ... and inside both a closure and an arrow function getFunction() is STILL the enclosing
        // #[Mutates] method: a rule must check isInAnonymousFunction() itself or it silently
        // inherits the permission.
        [58, 'Assign target=$this->count in=Probe\\Writes::annotated closure=yes trait=- function-has-Mutates'],
        [60, 'Assign target=other in=Probe\\Writes::annotated closure=no trait=- function-has-Mutates'],
        [60, 'PostInc target=$this->count in=Probe\\Writes::annotated closure=yes trait=- function-has-Mutates'],
    ];

    private const array EXPECTED_TRAIT = [
        [9, 'ClassPropertyNode(inTrait) target=$this->counter in=Probe\\UsesCountsA::- closure=no trait=Probe\\Counts'],
        [9, 'ClassPropertyNode(inTrait) target=$this->counter in=Probe\\UsesCountsB::- closure=no trait=Probe\\Counts'],
        [13, 'PostInc target=$this->counter in=Probe\\UsesCountsA::bump closure=no trait=Probe\\Counts'],
        [13, 'PostInc target=$this->counter in=Probe\\UsesCountsB::bump closure=no trait=Probe\\Counts'],
    ];

    private const array EXPECTED_HOOKS = [
        [9, 'ClassPropertyNode(hooks:set) target=$this->name in=Probe\\Hooked::- closure=no trait=-'],
        [11, 'Assign target=$this->name in=Probe\\Hooked::$name::set closure=no trait=- hook=name::set'],
        [15, 'ClassPropertyNode(hooks:get) target=$this->full in=Probe\\Hooked::- closure=no trait=-'],
        [19, 'ClassPropertyNode target=$this->first in=Probe\\Hooked::- closure=no trait=-'],
        [20, 'ClassPropertyNode target=$this->last in=Probe\\Hooked::- closure=no trait=-'],
        [22, 'ClassPropertyNode target=$this->asymmetric in=Probe\\Hooked::- closure=no trait=-'],
        [25, 'ClassPropertyNode(hooks:set)(promoted) target=$this->promotedHooked in=Probe\\Hooked::__construct closure=no trait=-'],
        [26, 'Assign target=$this->promotedHooked in=Probe\\Hooked::$promotedHooked::set closure=no trait=- hook=promotedHooked::set'],
    ];
    protected function getRule(): Rule
    {
        return new WriteNodeProbeRule();
    }

    public function testPropertyWriteNodes(): void
    {
        $this->assertProbe('writes.php', self::EXPECTED_WRITES);
    }

    public function testTraitIsAnalysedPerUsingClass(): void
    {
        $this->assertProbe('trait.php', self::EXPECTED_TRAIT);
    }

    public function testPropertyHooks(): void
    {
        $this->assertProbe('hooks.php', self::EXPECTED_HOOKS);
    }

    /**
     * @param list<array{int, string}> $expected
     */
    private function assertProbe(string $file, array $expected): void
    {
        $actual = array_map(
            static fn (Error $error): array => [(int) $error->getLine(), $error->getMessage()],
            $this->gatherAnalyserErrors([self::FIXTURES . $file]),
        );
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }
}
