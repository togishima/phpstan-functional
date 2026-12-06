<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\InvalidMutablePropertyRule;
use PhpstanFunctional\Rule\InvalidMutatesMethodRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class InvalidMutableRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/InvalidMutable/';
    private const string NS = 'App\Domain\InvalidMutable\\';

    protected function getRule(): Rule
    {
        $scopeFilter = new ScopeFilter(['App\Domain'], [], [], __DIR__);

        return new CompositeRule([
            new InvalidMutablePropertyRule($scopeFilter),
            new InvalidMutatesMethodRule($scopeFilter),
        ]);
    }

    public function testAttributeMisuse(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'attributes.php', InvalidMutablePropertyRule::IDENTIFIER, [
            [58, '#[Mutable] on property Invalid::$missing requires a reason.'],
            [61, '#[Mutable] on property Invalid::$empty has an empty reason.'],
            [64, '#[Mutable] on property Invalid::$whitespace has an empty reason.'],
            [67, '#[Mutable] on property Invalid::$undefinedConstant must have a reason that resolves to a known string.'],
            [70, '#[Mutable] on property Invalid::$notAString must have a reason that resolves to a known string.'],
            [73, '#[Mutable] is declared more than once on property Invalid::$duplicate.'],
            [76, '#[Mutable] on property Invalid::$readonly contradicts its readonly modifier.'],
            [79, '#[Mutates] is not allowed on property Invalid::$mutatesOnProperty; it marks methods.'],
            [83, '#[Mutates] is not allowed on property Invalid::$both; it marks methods.'],
            [86, '#[Mutable] on property Invalid::$promotedReadonly contradicts its readonly modifier.'],
            [88, '#[Mutable] on property Invalid::$promotedMissing requires a reason.'],
            [94, '#[Mutable] is not allowed on method Invalid::mutableOnMethod(); it marks properties.'],
            [97, '#[Mutates] on method Invalid::mutatesWithoutReason() requires a reason.'],
            [100, '#[Mutates] on method Invalid::mutatesBlank() has an empty reason.'],
            [103, '#[Mutates] on method Invalid::mutatesEmptyConstant() has an empty reason.'],
            [106, '#[Mutates] is declared more than once on method Invalid::mutatesTwice().'],
            [111, '#[Mutable] is not allowed on parameter $mutableParameter of method Invalid::parameters(); only properties (incl. promoted constructor parameters) are supported.'],
            [112, '#[Mutates] is not allowed on parameter $mutatesParameter of method Invalid::parameters(); only properties (incl. promoted constructor parameters) are supported.'],
            [119, '#[Mutable] on property ReadonlyClass::$value contradicts its readonly class.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', InvalidMutablePropertyRule::IDENTIFIER, []);
    }
}
