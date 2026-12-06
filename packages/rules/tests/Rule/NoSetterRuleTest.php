<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\NoSetterRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;

/**
 * @extends RuleTestCase<NoSetterRule>
 */
final class NoSetterRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/NoSetter/';
    private const string NS = 'App\Domain\NoSetter\\';

    protected function getRule(): Rule
    {
        $scopeFilter = new ScopeFilter(['App\Domain'], [], [], __DIR__);

        return new NoSetterRule($scopeFilter);
    }

    public function testSetterNames(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'setters.php', NoSetterRule::IDENTIFIER, [
            [11, 'Method NameAware::setName() is a setter; public and protected setters are not allowed.'],
            [16, 'Method Model::setOwner() is a setter; public and protected setters are not allowed.'],
            [23, 'Method Customer::setName() is a setter; public and protected setters are not allowed.'],
            [25, 'Method Customer::SetEmail() is a setter; public and protected setters are not allowed.'],
            [27, 'Method Customer::SETAddress() is a setter; public and protected setters are not allowed.'],
            [29, 'Method Customer::setAge() is a setter; public and protected setters are not allowed.'],
            [31, 'Method Customer::setDefault() is a setter; public and protected setters are not allowed.'],
            [33, 'Method Customer::setStatus() is a setter; public and protected setters are not allowed.'],
            [36, 'Magic method Customer::__set() makes arbitrary properties writable and is not allowed.'],
            [60, 'Magic method PrivateMagic::__SET() makes arbitrary properties writable and is not allowed.'],
            [65, 'Method FirstLabelled::setLabel() is a setter; public and protected setters are not allowed.'],
            [65, 'Method SecondLabelled::setLabel() is a setter; public and protected setters are not allowed.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', NoSetterRule::IDENTIFIER, [

        ], self::NS);
    }
}
