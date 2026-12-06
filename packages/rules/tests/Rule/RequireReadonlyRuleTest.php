<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\RequireReadonlyRule;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * @extends RuleTestCase<RequireReadonlyRule>
 */
final class RequireReadonlyRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/RequireReadonly/';

    protected function getRule(): Rule
    {
        return new RequireReadonlyRule(new ScopeFilter(
            includeNamespaces: ['App\\Domain\\'],
            excludeNamespaces: ['App\\Domain\\Legacy'],
            excludePaths: [],
            baseDirectory: __DIR__,
        ));
    }

    public function testInScopeFixture(): void
    {
        $this->assertErrors(self::FIXTURES . 'in-scope.php', [
            [12, 'Property App\Domain\PlainProperty::$count must be readonly or explicitly marked #[Mutable].'],
            // Promoted property: exactly one diagnostic (no double report).
            [18, 'Property App\Domain\PromotedProperty::$name must be readonly or explicitly marked #[Mutable].'],
            // Same short name, different FQCN: not our attribute.
            [65, 'Property App\Domain\ForeignMutableAttribute::$count must be readonly or explicitly marked #[Mutable].'],
            // @readonly + @phpstan-allow-private-mutation is not treated as immutable.
            [77, 'Property App\Domain\PhpDocReadonly::$privatelyMutable must be readonly or explicitly marked #[Mutable].'],
            // One statement, two properties: one diagnostic each.
            [105, 'Property App\Domain\MultipleInOneStatement::$a must be readonly or explicitly marked #[Mutable].'],
            [105, 'Property App\Domain\MultipleInOneStatement::$b must be readonly or explicitly marked #[Mutable].'],
            [111, 'Property class@anonymous::$x must be readonly or explicitly marked #[Mutable].'],
        ]);
    }

    public function testOutOfScopeFixture(): void
    {
        // App\DomainExtra (namespace boundary), App\Domain\Legacy (exclude wins), App (outside).
        $this->assertErrors(self::FIXTURES . 'out-of-scope.php', []);
    }

    public function testTraitPropertyIsReportedInContextOfUsingClass(): void
    {
        // The trait body is analysed once per using class; the reflection is the user's.
        $this->assertErrors(self::FIXTURES . 'trait.php', [
            [9, 'Property App\Domain\UsesTrait::$counter must be readonly or explicitly marked #[Mutable].'],
        ]);
    }

    public function testPhp84PropertyHooks(): void
    {
        $this->assertErrors(self::FIXTURES . 'hooks.php', [
            // Backed hooked properties cannot be readonly in PHP: #[Mutable] is the only fix.
            [12, 'Property App\Domain\HookedProperties::$name must be readonly or explicitly marked #[Mutable].'],
            [31, 'Property App\Domain\HookedProperties::$promotedHooked must be readonly or explicitly marked #[Mutable].'],
            // private(set) restricts who writes, not whether it is written.
            [39, 'Property App\Domain\AsymmetricVisibility::$count must be readonly or explicitly marked #[Mutable].'],
        ]);
    }

    public function testErrorCarriesTip(): void
    {
        $errors = $this->gatherAnalyserErrors([self::FIXTURES . 'in-scope.php']);
        self::assertNotSame([], $errors);
        self::assertStringContainsString('#[\PhpstanFunctional\Attribute\Mutable', (string) $errors[0]->getTip());
    }

    /**
     * Asserts the exact list of errors including line numbers and the stable identifier.
     *
     * @param list<array{int, string}> $expected
     */
    private function assertErrors(string $file, array $expected): void
    {
        $actual = array_map(
            static fn (Error $error): array => [$error->getLine(), $error->getIdentifier(), $error->getMessage()],
            $this->gatherAnalyserErrors([$file]),
        );
        $expected = array_map(
            static fn (array $e): array => [$e[0], RequireReadonlyRule::IDENTIFIER, $e[1]],
            $expected,
        );
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }
}
