<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Collector\MutationCollector;
use PhpstanFunctional\Rule\HiddenMutationRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\MarkerCheck;

/**
 * functional.hiddenMutation (experimental, logs/p3-neon-plan.md Unit P3-4) as a whole-program
 * analysis. RuleTestCase always runs with isOnlyFilesAnalysis() = false; the files-only
 * behaviour is covered with the real binary in Integration\HiddenMutationSingleFileTest.
 *
 * @extends RuleTestCase<HiddenMutationRule>
 */
final class HiddenMutationRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/HiddenMutation/';

    private const array CROSS_FILE = ['Counter.php', 'Mid.php', 'Top.php', 'OutOfScope.php', 'UsesRelay.php'];

    private const string NOT_MARKED = '%s, but %s is not marked #[Mutates].';

    protected function getRule(): Rule
    {
        return new HiddenMutationRule();
    }

    protected function getCollectors(): array
    {
        return [new MutationCollector(new ScopeFilter(['App\Domain'], [], [], __DIR__))];
    }

    /**
     * Callee mutation reported at the caller across files: 1-hop to #[Mutates], 1-hop to an
     * unannotated direct write, the 2-hop chain Top::entry() -> Mid::step() ->
     * Counter::increment(), mutual recursion (silent without a mutation, every caller once
     * with one) and propagation through an out-of-scope class that is itself never reported.
     */
    public function testCrossFilePropagation(): void
    {
        $this->assertErrors(self::CROSS_FILE, [
            ['Mid.php', 19, self::call('$this->counter->increment()', 'Mid::step()', 'Counter::increment() (#[Mutates])')],
            ['Mid.php', 40, self::call('$this->top?->loopA()', 'Mid::loopB()', 'Top::loopA() -> Counter::increment() (#[Mutates])')],
            ['Top.php', 18, self::call('$this->mid->step()', 'Top::entry()', 'Mid::step() -> Counter::increment() (#[Mutates])')],
            ['Top.php', 34, self::call('$this->counter->sneakyReset()', 'Top::reset()', 'Counter::sneakyReset() (writes $this->count)')],
            ['Top.php', 46, self::call('$this->mid->loopB()', 'Top::loopA()', 'Mid::loopB() -> Top::loopA() -> Counter::increment() (#[Mutates])')],
            ['Top.php', 47, self::call('$this->counter->increment()', 'Top::loopA()', 'Counter::increment() (#[Mutates])')],
            ['UsesRelay.php', 17, self::call('$this->relay->forward()', 'UsesRelay::run()', 'Vendorish\HiddenMutation\Relay::forward() -> Counter::increment() (#[Mutates])')],
        ]);
    }

    /**
     * Same-file cases: nested writes, call forms, pure callees, #[Mutates] callers,
     * constructor, recursion, closures, dynamic/foreign receivers (silent), inheritance,
     * interfaces and traits.
     */
    public function testSameFileCases(): void
    {
        $nested = static fn (string $what, string $where): string => sprintf(self::NOT_MARKED, sprintf("Mutation of %s in %s changes another object's state", $what, $where), $where);
        $nw = 'Cart::nestedWrites()';
        $this->assertErrors(['local.php'], [
            ['local.php', 53, $nested('$this->item->qty', $nw)],
            ['local.php', 54, $nested('$this->item->qty', $nw)],
            ['local.php', 55, $nested('$this->item->qty', $nw)],
            ['local.php', 56, $nested('$this->item->qty', $nw)],
            ['local.php', 57, $nested('$this->items[...]->qty', $nw)],
            ['local.php', 58, $nested('$this->item->qty', $nw)],
            ['local.php', 58, $nested('$this->maybe->qty', $nw)],
            ['local.php', 59, $nested('$this->item->qty', $nw)],
            ['local.php', 60, $nested('$this->item->qty', $nw)],
            ['local.php', 72, self::call('$this->item->bump()', 'Cart::oneHop()', 'Item::bump() (#[Mutates])')],
            ['local.php', 77, self::call('$this->maybe?->bump()', 'Cart::nullsafe()', 'Item::bump() (#[Mutates])')],
            ['local.php', 82, self::call('$this->maybe->bump()', 'Cart::nullableWithoutNullsafe()', 'Item::bump() (#[Mutates])')],
            ['local.php', 87, self::call('$this->items[...]->bump()', 'Cart::throughArray()', 'Item::bump() (#[Mutates])')],
            ['local.php', 92, self::call('$this->either->bump()', 'Cart::union()', 'Item::bump() (#[Mutates])')],
            ['local.php', 97, self::call('$this->recalc()', 'Cart::helperCall()', 'Cart::recalc() (writes $this->total)')],
            ['local.php', 108, self::call('$this->middle()', 'Cart::twoHop()', 'Cart::middle() -> Item::bump() (#[Mutates])')],
            ['local.php', 113, self::call('$this->item->bump()', 'Cart::middle()', 'Item::bump() (#[Mutates])')],
            ['local.php', 118, self::call('self::recalc()', 'Cart::selfAndStatic()', 'Cart::recalc() (writes $this->total)')],
            ['local.php', 119, self::call('static::recalc()', 'Cart::selfAndStatic()', 'Cart::recalc() (writes $this->total)')],
            ['local.php', 149, self::call('$this->mutPong()', 'Cart::mutPing()', 'Cart::mutPong() -> Item::bump() (#[Mutates])')],
            ['local.php', 154, self::call('$this->mutPing()', 'Cart::mutPong()', 'Cart::mutPing() -> Cart::mutPong() -> Item::bump() (#[Mutates])')],
            ['local.php', 155, self::call('$this->item->bump()', 'Cart::mutPong()', 'Item::bump() (#[Mutates])')],
            ['local.php', 163, 'Call to $this->item->bump() inside a closure in Cart::closures() mutates state through Item::bump() (#[Mutates]); closures do not inherit #[Mutates].'],
            ['local.php', 165, "Mutation of \$this->item->qty inside a closure in Cart::closures() changes another object's state; closures do not inherit #[Mutates]."],
            ['local.php', 174, 'Call to $this->item->bump() inside a closure in Cart::deferred() mutates state through Item::bump() (#[Mutates]); closures do not inherit #[Mutates].'],
            ['local.php', 216, self::call('parent::touch()', 'Derived::viaParent()', 'Base::touch() (writes $this->n)')],
            ['local.php', 221, self::call('$this->touch()', 'Derived::inherited()', 'Base::touch() (writes $this->n)')],
            ['local.php', 264, self::call('$this->mem->save()', 'UsesRepo::viaConcrete()', 'MemRepo::save() (#[Mutates])')],
            ['local.php', 269, self::call('$this->store->put()', 'UsesRepo::viaMarkedInterface()', 'Store::put() (#[Mutates])')],
            ['local.php', 277, self::call('$this->item->bump()', 'TraitUser::bumpFromTrait()', 'Item::bump() (#[Mutates])')],
            ['local.php', 291, self::call('$this->bumpFromTrait()', 'TraitUser::callsTrait()', 'TraitUser::bumpFromTrait() -> Item::bump() (#[Mutates])')],
        ]);
    }

    /**
     * Summaries are rebuilt from the collected data on every run (no state survives between
     * analyses), and every source node is reported at most once — including the virtual
     * MethodCall PHPStan adds for each nullsafe call.
     */
    public function testRerunsAreIdenticalAndDuplicateFree(): void
    {
        $files = array_map(static fn (string $f): string => self::FIXTURES . $f, ['local.php', ...self::CROSS_FILE]);
        $first = $this->flatten($files);
        $second = $this->flatten(array_reverse($files));
        $third = $this->flatten($files);

        self::assertCount(38, $first);
        self::assertSame($first, $second);
        self::assertSame($first, $third);
        self::assertSame(count($first), count(array_unique(array_map(static fn (array $e): string => $e[0] . ':' . $e[1], $first))) + 1, 'only local.php:58 has two errors (two destructured targets)');
    }

    public function testErrorsCarryIdentifierAndTip(): void
    {
        $errors = $this->gatherAnalyserErrors([self::FIXTURES . 'local.php']);
        self::assertNotSame([], $errors);
        foreach ($errors as $error) {
            self::assertSame(HiddenMutationRule::IDENTIFIER, $error->getIdentifier());
            self::assertStringContainsString('#[\PhpstanFunctional\Attribute\Mutates', (string) $error->getTip());
        }
    }

    private static function call(string $what, string $where, string $chain): string
    {
        return sprintf(self::NOT_MARKED, sprintf('Call to %s in %s mutates state through %s', $what, $where, $chain), $where);
    }

    /**
     * @param list<string> $files fixture file names
     * @param list<array{string, int, string}> $expected [file, line, message without the fixture namespaces]
     */
    private function assertErrors(array $files, array $expected): void
    {
        $actual = $this->flatten(array_map(static fn (string $f): string => self::FIXTURES . $f, $files));
        sort($expected);
        self::assertSame($expected, $actual);

        foreach ($files as $file) {
            $perLine = [];
            foreach ($expected as [$f, $line]) {
                if ($f === $file) {
                    $perLine[$line] = ($perLine[$line] ?? 0) + 1;
                }
            }
            ksort($perLine);
            self::assertSame(MarkerCheck::expectedCounts(self::FIXTURES . $file), $perLine, 'Expectations disagree with // E markers in ' . $file);
        }
    }

    /**
     * @param list<string> $files
     * @return list<array{string, int, string}>
     */
    private function flatten(array $files): array
    {
        $actual = array_map(
            static fn (Error $error): array => [
                basename($error->getFile()),
                (int) $error->getLine(),
                str_replace(['App\Domain\HiddenMutation\Local\\', 'App\Domain\HiddenMutation\\'], '', $error->getMessage()),
            ],
            $this->gatherAnalyserErrors($files),
        );
        sort($actual);

        return $actual;
    }
}
