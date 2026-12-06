<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\RequireReadonlyRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;

/**
 * functional.requireReadonly with mutableMustBePrivate (presets/recommended.neon).
 * Without the option (P0 behaviour) see RequireReadonlyRuleTest.
 *
 * @extends RuleTestCase<RequireReadonlyRule>
 */
final class RequireReadonlyMutablePrivateTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURE = __DIR__ . '/../Fixtures/RequireReadonly/mutable-visibility.php';

    private bool $mutableMustBePrivate = true;

    protected function getRule(): Rule
    {
        return new RequireReadonlyRule(new ScopeFilter(['App\Domain'], [], [], __DIR__), $this->mutableMustBePrivate);
    }

    public function testMutablePropertiesMustBePrivate(): void
    {
        $this->assertRuleErrors(self::FIXTURE, RequireReadonlyRule::IDENTIFIER, [
            [15, 'Property Account::$publicBalance is #[Mutable] and public; mutable properties must be private.'],
            [18, 'Property Account::$protectedBalance is #[Mutable] and protected; mutable properties must be private.'],
            [21, 'Property Account::$asymmetric is #[Mutable] and public; mutable properties must be private.'],
            [24, 'Property Account::$promotedPublic is #[Mutable] and public; mutable properties must be private.'],
            [30, 'Property Account::$plain must be readonly or explicitly marked #[Mutable].'],
        ], 'App\Domain\MutableVisibility\\');
    }

    public function testWithoutTheOptionOnlyTheP0DiagnosticRemains(): void
    {
        $this->mutableMustBePrivate = false;
        $this->assertRuleErrors(self::FIXTURE, RequireReadonlyRule::IDENTIFIER, [
            [30, 'Property Account::$plain must be readonly or explicitly marked #[Mutable].'],
        ], 'App\Domain\MutableVisibility\\', checkMarkers: false);
    }
}
