<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\NoMutablePropertyTypeRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Support\TypeMutabilityClassifier;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;

/**
 * @extends RuleTestCase<NoMutablePropertyTypeRule>
 */
final class NoMutablePropertyTypeRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/NoMutablePropertyType/';
    private const string NS = 'App\Domain\NoMutablePropertyType\\';

    /** @var list<string> */
    private array $mutableTypes = [];

    /** @var list<string> */
    private array $immutableTypes = [];

    private bool $reportUnknownTypes = false;

    protected function getRule(): Rule
    {
        return new NoMutablePropertyTypeRule(
            new ScopeFilter(['App\Domain'], [], [], __DIR__),
            new TypeMutabilityClassifier($this->mutableTypes, $this->immutableTypes),
            $this->reportUnknownTypes,
        );
    }

    public function testKnownMutableTypesAreReportedAndUnknownIsNot(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'types.php', NoMutablePropertyTypeRule::IDENTIFIER, [
            [34, 'Property Event::$at of type DateTime holds mutable state: DateTime is a known mutable type.'],
            [47, 'Property Holder::$plain of type DateTime holds mutable state: DateTime is a known mutable type.'],
            [50, 'Property Holder::$promoted of type DateTime holds mutable state: DateTime is a known mutable type.'],
            [56, 'Property Holder::$union of type DateTime|int holds mutable state: DateTime is a known mutable type.'],
            [57, 'Property Holder::$nullable of type DateTime|null holds mutable state: DateTime is a known mutable type.'],
            [58, 'Property Holder::$event of type Event holds mutable state: DateTime is a known mutable type (via Event::$at).'],
            [59, 'Property Holder::$counter of type Counter holds mutable state: Counter declares #[Mutable] property Counter::$count.'],
            [60, 'Property Holder::$myDate of type MyDate holds mutable state: MyDate is a DateTime, a known mutable type.'],
            [61, 'Property Holder::$arrayObject of type ArrayObject holds mutable state: ArrayObject is a known mutable type.'],
            [62, 'Property Holder::$storage of type SplObjectStorage holds mutable state: SplObjectStorage is a known mutable type.'],
            [63, 'Property Holder::$std of type stdClass holds mutable state: stdClass is a known mutable type.'],
            [66, 'Property Holder::$shape of type array{at: DateTime, n: int} holds mutable state: DateTime is a known mutable type.'],
            [70, 'Property Holder::$list of type list<DateTime> holds mutable state: DateTime is a known mutable type.'],
        ], self::NS);
    }

    public function testReportUnknownTypes(): void
    {
        $this->reportUnknownTypes = true;
        $errors = $this->gatherAnalyserErrors([self::FIXTURES . 'types.php']);
        $unknown = [];
        foreach ($errors as $error) {
            if (str_contains($error->getMessage(), 'cannot be shown to be immutable')) {
                $unknown[] = [$error->getLine(), str_replace(self::NS, '', $error->getMessage())];
            }
        }

        self::assertSame([
            [73, 'Property Holder::$untypedArray of type array cannot be shown to be immutable: mixed may hold any object.'],
            [94, 'Property Unknowns::$notFinal of type NotFinal cannot be shown to be immutable: NotFinal is neither a readonly class nor final.'],
            [95, 'Property Unknowns::$clock of type Clock cannot be shown to be immutable: Clock is an interface; its implementations are not known.'],
            [96, 'Property Unknowns::$dateInterface of type DateTimeInterface cannot be shown to be immutable: DateTimeInterface is an interface; its implementations are not known.'],
            [97, 'Property Unknowns::$mixed of type mixed cannot be shown to be immutable: mixed may hold any object.'],
            [98, 'Property Unknowns::$object of type object cannot be shown to be immutable: object is not a known class.'],
            [99, 'Property Unknowns::$closure of type Closure cannot be shown to be immutable: built-in class Closure has no known mutability.'],
            [101, 'Property Unknowns::$listOfUnknown of type list<NotFinal> cannot be shown to be immutable: NotFinal is neither a readonly class nor final.'],
        ], $unknown);
        // The known mutable diagnostics are unchanged.
        self::assertCount(13 + 8, $errors);
    }

    public function testConfiguredMutableAndImmutableTypes(): void
    {
        $this->reportUnknownTypes = true;
        // NEON single-quoted spellings arrive with doubled or leading backslashes.
        $this->mutableTypes = ['App\\\\Domain\\\\NoMutablePropertyType\\\\Config\\\\Registry'];
        $this->immutableTypes = ['\App\Domain\NoMutablePropertyType\Config\Clock', 'DateTime'];

        $this->assertRuleErrors(self::FIXTURES . 'config.php', NoMutablePropertyTypeRule::IDENTIFIER, [
            [18, 'Property Holder::$registry of type Registry holds mutable state: Registry is a known mutable type.'],
        ], self::NS . 'Config\\');
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', NoMutablePropertyTypeRule::IDENTIFIER, []);
    }

    public function testEmptyConfiguredTypeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TypeMutabilityClassifier(['\\']);
    }
}
