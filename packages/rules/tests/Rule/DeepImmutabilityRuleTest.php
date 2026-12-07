<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\DeepImmutabilityRule;
use PhpstanFunctional\Rule\NoMutablePropertyTypeRule;
use PhpstanFunctional\Support\DeepImmutabilityAnalyzer;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Support\TypeMutabilityClassifier;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * The plan's acceptance list (logs/p3-neon-plan.md, Unit P3-3): generic substitution with
 * path traces, multi-level graphs, cycles in both entry orders, the depth cap, diamond
 * memoization, unknowns, exemptions, configured types and the boundary with
 * functional.noMutablePropertyType.
 *
 * @extends RuleTestCase<Rule<Node>>
 */
final class DeepImmutabilityRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/DeepImmutability/';
    private const string NS = 'App\Domain\DeepImmutability\\';

    private const string MUTABLE = ' breaks the deep immutability of ';

    /** @var list<string> */
    private array $mutableTypes = [];

    /** @var list<string> */
    private array $immutableTypes = [];

    private int $maxDepth = DeepImmutabilityAnalyzer::DEFAULT_MAX_DEPTH;

    /** Also run functional.noMutablePropertyType, with the matching boundary switch. */
    private bool $withNoMutablePropertyType = false;

    private bool $reportUnknownTypes = false;

    /** @var array<string, CompositeRule> one instance per configuration */
    private array $rules = [];

    /**
     * RuleTestCase builds its analyser once per test; the rules are resolved per node so
     * a test can change the configuration between two runs.
     */
    protected function getRule(): Rule
    {
        $current = fn (): CompositeRule => $this->currentRule();

        /** @implements Rule<Node> */
        return new class ($current) implements Rule {
            /** @param \Closure(): CompositeRule $current */
            public function __construct(private readonly \Closure $current) {}

            public function getNodeType(): string
            {
                return Node::class;
            }

            public function processNode(Node $node, Scope $scope): array
            {
                return ($this->current)()->processNode($node, $scope);
            }
        };
    }

    private function currentRule(): CompositeRule
    {
        $key = serialize([$this->mutableTypes, $this->immutableTypes, $this->maxDepth, $this->withNoMutablePropertyType, $this->reportUnknownTypes]);

        return $this->rules[$key] ??= $this->buildRule();
    }

    private function buildRule(): CompositeRule
    {
        $scopeFilter = new ScopeFilter(['App\Domain'], [], [], __DIR__);
        $classifier = new TypeMutabilityClassifier($this->mutableTypes, $this->immutableTypes);
        $rules = [new DeepImmutabilityRule(
            $scopeFilter,
            new DeepImmutabilityAnalyzer($this->mutableTypes, $this->immutableTypes, $this->maxDepth),
            $classifier,
            $this->withNoMutablePropertyType,
            $this->reportUnknownTypes,
        )];
        if ($this->withNoMutablePropertyType) {
            $rules[] = new NoMutablePropertyTypeRule($scopeFilter, $classifier, $this->reportUnknownTypes);
        }

        return new CompositeRule($rules);
    }

    public function testGenericSubstitutionGraphsAndExemptions(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'generics.php', DeepImmutabilityRule::IDENTIFIER, [
            // T of DateTime: mutable in every specialization (Box<T> with an unbounded T is not reported).
            [38, 'Property Generics\DateBox::$value breaks the deep immutability of Generics\DateBox: DateTime is a known mutable type (path: Generics\DateBox::$value).'],
            [53, 'Property Generics\Holder::$mutableBox breaks the deep immutability of Generics\Holder: DateTime is a known mutable type (path: Generics\Holder::$mutableBox -> Generics\Box<DateTime>::$value).'],
            [55, 'Property Generics\Holder::$listBox breaks the deep immutability of Generics\Holder: DateTime is a known mutable type (path: Generics\Holder::$listBox -> Generics\Box<list<DateTime>>::$value).'],
            [56, 'Property Generics\Holder::$nestedMutable breaks the deep immutability of Generics\Holder: DateTime is a known mutable type (path: Generics\Holder::$nestedMutable -> Generics\Outer<Generics\Box<DateTime>>::$inner -> Generics\Box<DateTime>::$value).'],
            [58, 'Property Generics\Holder::$boxes breaks the deep immutability of Generics\Holder: DateTime is a known mutable type (path: Generics\Holder::$boxes -> Generics\Box<DateTime>::$value).'],
            [59, 'Property Generics\Holder::$unionBox breaks the deep immutability of Generics\Holder: DateTime is a known mutable type (path: Generics\Holder::$unionBox -> Generics\Box<DateTime>::$value).'],
            // Three levels: Order -> Line -> Product -> DateTime; each broken claim is reported.
            [66, 'Property Generics\Product::$releasedAt breaks the deep immutability of Generics\Product: DateTime is a known mutable type (path: Generics\Product::$releasedAt).'],
            [71, 'Property Generics\Line::$product breaks the deep immutability of Generics\Line: DateTime is a known mutable type (path: Generics\Line::$product -> Generics\Product::$releasedAt).'],
            [77, 'Property Generics\Order::$lines breaks the deep immutability of Generics\Order: DateTime is a known mutable type (path: Generics\Order::$lines -> Generics\Line::$product -> Generics\Product::$releasedAt).'],
            // Three levels ending in a #[Mutable] property.
            [89, 'Property Generics\Report::$tally breaks the deep immutability of Generics\Report: Generics\Tally declares #[Mutable] property Generics\Tally::$count (path: Generics\Report::$tally).'],
            [94, 'Property Generics\Summary::$report breaks the deep immutability of Generics\Summary: Generics\Tally declares #[Mutable] property Generics\Tally::$count (path: Generics\Summary::$report -> Generics\Report::$tally).'],
            // A final class with only readonly properties claims immutability too.
            [101, 'Property Generics\Stamp::$box breaks the deep immutability of Generics\Stamp: DateTime is a known mutable type (path: Generics\Stamp::$box -> Generics\Box<DateTime>::$value).'],
        ], self::NS);
    }

    public function testCyclesAnalysedAFirst(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'cycles.php', DeepImmutabilityRule::IDENTIFIER, [
            [41, 'Property Cycles\DirtyA::$b breaks the deep immutability of Cycles\DirtyA: DateTime is a known mutable type (path: Cycles\DirtyA::$b -> Cycles\DirtyB::$at).'],
            [46, 'Property Cycles\DirtyB::$at breaks the deep immutability of Cycles\DirtyB: DateTime is a known mutable type (path: Cycles\DirtyB::$at).'],
            [58, 'Property Cycles\CycleHolder::$dirtyNode breaks the deep immutability of Cycles\CycleHolder: DateTime is a known mutable type (path: Cycles\CycleHolder::$dirtyNode -> Cycles\GenericNode<DateTime>::$value).'],
            [61, 'Property Cycles\CycleHolder::$dirtyA breaks the deep immutability of Cycles\CycleHolder: DateTime is a known mutable type (path: Cycles\CycleHolder::$dirtyA -> Cycles\DirtyA::$b -> Cycles\DirtyB::$at).'],
            [62, 'Property Cycles\CycleHolder::$dirtyB breaks the deep immutability of Cycles\CycleHolder: DateTime is a known mutable type (path: Cycles\CycleHolder::$dirtyB -> Cycles\DirtyB::$at).'],
        ], self::NS);
    }

    public function testCyclesAnalysedBFirst(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'cycles-reverse.php', DeepImmutabilityRule::IDENTIFIER, [
            [11, 'Property CyclesReverse\ReverseHolder::$dirtyB breaks the deep immutability of CyclesReverse\ReverseHolder: DateTime is a known mutable type (path: CyclesReverse\ReverseHolder::$dirtyB -> CyclesReverse\DirtyB::$at).'],
            [12, 'Property CyclesReverse\ReverseHolder::$dirtyA breaks the deep immutability of CyclesReverse\ReverseHolder: DateTime is a known mutable type (path: CyclesReverse\ReverseHolder::$dirtyA -> CyclesReverse\DirtyA::$b -> CyclesReverse\DirtyB::$at).'],
            [18, 'Property CyclesReverse\DirtyB::$at breaks the deep immutability of CyclesReverse\DirtyB: DateTime is a known mutable type (path: CyclesReverse\DirtyB::$at).'],
            [23, 'Property CyclesReverse\DirtyA::$b breaks the deep immutability of CyclesReverse\DirtyA: DateTime is a known mutable type (path: CyclesReverse\DirtyA::$b -> CyclesReverse\DirtyB::$at).'],
        ], self::NS);
    }

    /** One rule instance, both files, both file orders: identical diagnostics (no cache poisoning). */
    public function testCycleResultsDoNotDependOnAnalysisOrder(): void
    {
        $forward = $this->messages([self::FIXTURES . 'cycles.php', self::FIXTURES . 'cycles-reverse.php']);
        $backward = $this->messages([self::FIXTURES . 'cycles-reverse.php', self::FIXTURES . 'cycles.php']);

        self::assertCount(9, $forward);
        sort($forward);
        sort($backward);
        self::assertSame($forward, $backward);
    }

    public function testNonRegularRecursionHitsTheDepthCap(): void
    {
        $capped = '%s cannot be shown to be deeply immutable: the object graph is nested deeper than %d classes at NonRegular\Wrap (non-regular recursion?) (path: %s).';
        $expected = [
            [19, sprintf($capped, 'Property NonRegular\Wrap::$next', 16, 'NonRegular\Wrap::$next -> NonRegular\Wrap::$next -> NonRegular\Wrap::$next -> ... -> NonRegular\Wrap::$next -> NonRegular\Wrap::$next')],
            [29, sprintf($capped, 'Property NonRegular\WrapHolder::$clean', 16, 'NonRegular\WrapHolder::$clean -> NonRegular\Wrap<int>::$next -> NonRegular\Wrap<list<int>>::$next -> ... -> NonRegular\Wrap::$next -> NonRegular\Wrap::$next')],
            // A mutable member is found before the cap.
            [30, 'Property NonRegular\WrapHolder::$dirty breaks the deep immutability of NonRegular\WrapHolder: DateTime is a known mutable type (path: NonRegular\WrapHolder::$dirty -> NonRegular\Wrap<DateTime>::$value).'],
        ];
        $this->assertRuleErrors(self::FIXTURES . 'non-regular.php', DeepImmutabilityRule::IDENTIFIER, $expected, self::NS);
        // Deterministic: the same instance gives the same result again.
        $this->assertRuleErrors(self::FIXTURES . 'non-regular.php', DeepImmutabilityRule::IDENTIFIER, $expected, self::NS);
    }

    public function testConfiguredMaxDepth(): void
    {
        $this->maxDepth = 3;

        $messages = $this->messages([self::FIXTURES . 'non-regular.php']);
        self::assertCount(3, $messages);
        self::assertStringContainsString('nested deeper than 3 classes at NonRegular\Wrap', $messages[0]);
        self::assertStringContainsString('(path: NonRegular\Wrap::$next -> NonRegular\Wrap::$next -> NonRegular\Wrap::$next).', $messages[0]);
        self::assertStringContainsString('nested deeper than 3 classes', $messages[1]);
        self::assertStringContainsString(self::MUTABLE, $messages[2]);
    }

    /**
     * Holder -> Branch reaches Leaf within the cap (Branch::$direct) and past it
     * (Branch::$indirect -> Middle::$leaf). A memo entry made within the cap must not be
     * reused past it: both declaration orders, alone or together, report the cap.
     */
    public function testMemoizationRespectsTheDepthBudget(): void
    {
        $this->maxDepth = 3;
        $capped = 'Property %1$s\Holder::$a cannot be shown to be deeply immutable: the object graph is nested deeper than 3 classes at %1$s\Leaf (non-regular recursion?) (path: %1$s\Holder::$a -> %1$s\Branch::$indirect -> %1$s\Middle::$leaf).';

        $this->assertRuleErrors(self::FIXTURES . 'depth-budget.php', DeepImmutabilityRule::IDENTIFIER, [
            [27, sprintf($capped, 'DepthBudget')],
        ], self::NS);
        $this->assertRuleErrors(self::FIXTURES . 'depth-budget-reverse.php', DeepImmutabilityRule::IDENTIFIER, [
            [22, sprintf($capped, 'DepthBudgetReverse')],
        ], self::NS);

        // One rule instance, both files in both orders: the two declaration orders give the
        // same diagnostic.
        foreach ([['depth-budget.php', 'depth-budget-reverse.php'], ['depth-budget-reverse.php', 'depth-budget.php']] as $files) {
            $messages = array_map(
                static fn (string $message): string => str_replace('DepthBudgetReverse\\', 'DepthBudget\\', $message),
                $this->messages(array_map(static fn (string $file): string => self::FIXTURES . $file, $files)),
            );
            self::assertSame([sprintf($capped, 'DepthBudget'), sprintf($capped, 'DepthBudget')], $messages);
        }
    }

    public function testInvalidMaxDepthIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new DeepImmutabilityAnalyzer([], [], 0);
    }

    /**
     * Level0 holds Level1 through four properties, Level1 holds Level2 through four, ...
     * (12 levels): 4^11 paths per property without memoization, one walk per level with it.
     */
    public function testDiamondGraphIsMemoized(): void
    {
        $start = microtime(true);
        $this->assertRuleErrors(self::FIXTURES . 'diamond.php', DeepImmutabilityRule::IDENTIFIER, [
            [73, 'Property Diamond\DirtyLeaf::$at breaks the deep immutability of Diamond\DirtyLeaf: DateTime is a known mutable type (path: Diamond\DirtyLeaf::$at).'],
            ...self::dirtyLevel(78, 0),
            ...self::dirtyLevel(83, 1),
            ...self::dirtyLevel(88, 2),
            ...self::dirtyLevel(93, 3),
        ], self::NS);
        self::assertLessThan(10.0, microtime(true) - $start);
    }

    public function testUnknownsAreReported(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'unknowns.php', DeepImmutabilityRule::IDENTIFIER, [
            [15, 'Property Unknowns\Unknowns::$clock cannot be shown to be deeply immutable: Unknowns\Clock is an interface; its implementations are not known (path: Unknowns\Unknowns::$clock).'],
            [16, 'Property Unknowns\Unknowns::$closure cannot be shown to be deeply immutable: built-in class Closure has no known mutability (path: Unknowns\Unknowns::$closure).'],
            [17, 'Property Unknowns\Unknowns::$mixed cannot be shown to be deeply immutable: mixed may hold any object (path: Unknowns\Unknowns::$mixed).'],
            [18, 'Property Unknowns\Unknowns::$object cannot be shown to be deeply immutable: object is not a known class (path: Unknowns\Unknowns::$object).'],
            [20, 'Property Unknowns\Unknowns::$callable cannot be shown to be deeply immutable: callable may hold any object (path: Unknowns\Unknowns::$callable).'],
            [27, 'Property Unknowns\Inner::$clock cannot be shown to be deeply immutable: Unknowns\Clock is an interface; its implementations are not known (path: Unknowns\Inner::$clock).'],
            [32, 'Property Unknowns\Middle::$inner cannot be shown to be deeply immutable: Unknowns\Clock is an interface; its implementations are not known (path: Unknowns\Middle::$inner -> Unknowns\Inner::$clock).'],
        ], self::NS);
    }

    public function testConfiguredMutableAndImmutableTypes(): void
    {
        $this->mutableTypes = ['App\\\\Domain\\\\DeepImmutability\\\\Config\\\\Registry'];
        $this->immutableTypes = ['\App\Domain\DeepImmutability\Config\Clock', 'DateTime'];

        $this->assertRuleErrors(self::FIXTURES . 'config.php', DeepImmutabilityRule::IDENTIFIER, [
            [29, 'Property Config\Holder::$registry breaks the deep immutability of Config\Holder: Config\Registry is a known mutable type (path: Config\Holder::$registry -> Config\Box<Config\Registry>::$value).'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', DeepImmutabilityRule::IDENTIFIER, []);
    }

    /**
     * With noMutablePropertyType enabled, every property is reported by at most one of the
     * two rules, and together they report exactly the properties each reports alone.
     *
     * @return iterable<string, array{bool}>
     */
    public static function reportUnknownTypes(): iterable
    {
        yield 'unknown types fail open' => [false];
        yield 'reportUnknownTypes' => [true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reportUnknownTypes')]
    public function testNeverDoubleReportsWithNoMutablePropertyType(bool $reportUnknownTypes): void
    {
        $files = array_map(
            static fn (string $name): string => self::FIXTURES . $name,
            ['generics.php', 'cycles.php', 'unknowns.php', 'non-regular.php', 'config.php'],
        );
        $this->reportUnknownTypes = $reportUnknownTypes;

        $deepAlone = $this->reportedProperties($files, DeepImmutabilityRule::IDENTIFIER);

        $this->withNoMutablePropertyType = true;
        $errors = $this->gatherAnalyserErrors($files);
        $both = [];
        foreach ($errors as $error) {
            $both[] = self::property($error);
        }
        self::assertSame(array_values(array_unique($both)), $both, 'A property is reported by both rules');

        $p2 = $this->reportedPropertiesFrom($errors, NoMutablePropertyTypeRule::IDENTIFIER);
        $deep = $this->reportedPropertiesFrom($errors, DeepImmutabilityRule::IDENTIFIER);
        $union = array_values(array_unique([...$deepAlone, ...$p2]));
        sort($union);
        $together = [...$p2, ...$deep];
        sort($together);
        self::assertSame($union, $together, 'Enabling both rules must not lose a finding');

        // The generic trace survives next to P2 only while P2 fails open on Box<T>'s unknown T.
        self::assertSame(!$reportUnknownTypes, in_array('Generics\Holder::$mutableBox', $deep, true));
        // Direct DateTime belongs to noMutablePropertyType.
        self::assertContains('Generics\Product::$releasedAt', $p2);
        self::assertNotContains('Generics\Product::$releasedAt', $deep);
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function messages(array $files): array
    {
        return array_map(
            static fn (Error $error): string => str_replace(self::NS, '', $error->getMessage()),
            $this->gatherAnalyserErrors($files),
        );
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function reportedProperties(array $files, string $identifier): array
    {
        return $this->reportedPropertiesFrom($this->gatherAnalyserErrors($files), $identifier);
    }

    /**
     * @param list<Error> $errors
     * @return list<string>
     */
    private function reportedPropertiesFrom(array $errors, string $identifier): array
    {
        $properties = [];
        foreach ($errors as $error) {
            if ($error->getIdentifier() === $identifier) {
                $properties[] = self::property($error);
            }
        }

        return $properties;
    }

    /** `Generics\Holder::$box` from "Property App\Domain\DeepImmutability\Generics\Holder::$box ...". */
    private static function property(Error $error): string
    {
        if (preg_match('~^Property (\S+::\$\w+) ~', str_replace(self::NS, '', $error->getMessage()), $m) !== 1) {
            self::fail('Unexpected message: ' . $error->getMessage());
        }

        return $m[1];
    }

    /**
     * @return list<array{int, string}>
     */
    private static function dirtyLevel(int $line, int $level): array
    {
        $tail = [];
        for ($next = $level + 1; $next <= 3; $next++) {
            $tail[] = sprintf('Diamond\DirtyLevel%d::$a', $next);
        }
        $tail[] = 'Diamond\DirtyLeaf::$at';

        $errors = [];
        foreach (['a', 'b', 'c', 'd'] as $property) {
            $errors[] = [$line, sprintf(
                'Property Diamond\DirtyLevel%1$d::$%2$s breaks the deep immutability of Diamond\DirtyLevel%1$d: DateTime is a known mutable type (path: %3$s).',
                $level,
                $property,
                implode(' -> ', [sprintf('Diamond\DirtyLevel%d::$%s', $level, $property), ...$tail]),
            )];
        }

        return $errors;
    }
}
