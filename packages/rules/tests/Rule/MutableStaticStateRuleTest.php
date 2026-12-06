<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\MutableStaticStateRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;

/**
 * @extends RuleTestCase<MutableStaticStateRule>
 */
final class MutableStaticStateRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/MutableStaticState/';
    private const string NS = 'App\Domain\MutableStaticState\\';

    protected function getRule(): Rule
    {
        $scopeFilter = new ScopeFilter(['App\Domain'], [], [], __DIR__);

        return new MutableStaticStateRule($scopeFilter);
    }

    public function testStaticProperties(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'statics.php', MutableStaticStateRule::IDENTIFIER, [
            [13, 'Static property Registry::$public is shared mutable state; static properties are not allowed.'],
            [15, 'Static property Registry::$protected is shared mutable state; static properties are not allowed.'],
            [17, 'Static property Registry::$instance is shared mutable state; static properties are not allowed.'],
            [20, 'Static property Registry::$mutable is shared mutable state; static properties are not allowed.'],
            [22, 'Static property Registry::$a is shared mutable state; static properties are not allowed.'],
            [22, 'Static property Registry::$b is shared mutable state; static properties are not allowed.'],
            [36, 'Static property AbstractBase::$cache is shared mutable state; static properties are not allowed.'],
            [41, 'Static property FirstCounter::$count is shared mutable state; static properties are not allowed.'],
            [41, 'Static property SecondCounter::$count is shared mutable state; static properties are not allowed.'],
            [57, 'Static property class@anonymous::$anonymous is shared mutable state; static properties are not allowed.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', MutableStaticStateRule::IDENTIFIER, [

        ], self::NS);
    }
}
