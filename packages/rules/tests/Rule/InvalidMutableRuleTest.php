<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\InvalidMutableParameterRule;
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
            new InvalidMutableParameterRule($scopeFilter),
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
            [112, '#[Mutates] is not allowed on parameter $mutatesParameter of method Invalid::parameters(); it marks methods.'],
            [113, '#[Mutable] on parameter $missingReason of method Invalid::parameters() requires a reason.'],
            [114, '#[Mutable] on parameter $blankReason of method Invalid::parameters() has an empty reason.'],
            [115, '#[Mutable] on parameter $unresolvedReason of method Invalid::parameters() must have a reason that resolves to a known string.'],
            [116, '#[Mutable] is declared more than once on parameter $twice of method Invalid::parameters().'],
            [119, '#[Mutable] on parameter $inClosure of closure requires a reason.'],
            [120, '#[Mutates] is not allowed on parameter $inArrow of arrow function; it marks methods.'],
            [124, '#[Mutable] on parameter $bad of function withParameter() requires a reason.'],
            [129, '#[Mutable] on property ReadonlyClass::$value contradicts its readonly class.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', InvalidMutablePropertyRule::IDENTIFIER, []);
    }
}
