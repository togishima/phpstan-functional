<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\NoReferenceArrayItemRule;
use PhpstanFunctional\Rule\NoReferenceAssignRule;
use PhpstanFunctional\Rule\NoReferenceForeachRule;
use PhpstanFunctional\Rule\NoReferenceRule;
use PhpstanFunctional\Tests\Support\CompositeRule;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class NoReferenceRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/NoReference/';
    private const string NS = 'App\Domain\NoReference\\';

    protected function getRule(): Rule
    {
        $scopeFilter = new ScopeFilter(['App\Domain'], [], [], __DIR__);

        return new CompositeRule([new NoReferenceRule($scopeFilter), new NoReferenceAssignRule($scopeFilter), new NoReferenceForeachRule($scopeFilter), new NoReferenceArrayItemRule($scopeFilter)]);
    }

    public function testReferences(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'references.php', NoReferenceRule::IDENTIFIER, [
            [7, 'Parameter &$value of function increment() is passed by reference.'],
            [12, 'Function registry() returns by reference.'],
            [24, 'Parameter &$values of function variadicByReference() is passed by reference.'],
            [36, 'Parameter &$items of method Holder::byReference() is passed by reference.'],
            [38, 'Method Holder::itemsByReference() returns by reference.'],
            [43, 'Parameter &$b of method Holder::mixed() is passed by reference.'],
            [43, 'Parameter &$c of method Holder::mixed() is passed by reference.'],
            [48, 'Reference assignment (=&) is not allowed.'],
            [49, 'Reference assignment (=&) is not allowed.'],
            [50, 'foreach by reference (&$value) is not allowed.'],
            [52, 'foreach by reference (&$value) is not allowed.'],
            [54, 'foreach by reference (&$value) is not allowed.'],
            [58, 'Closure captures $copy by reference.'],
            [60, 'Parameter &$xs of closure is passed by reference.'],
            [61, 'Parameter &$x of arrow function is passed by reference.'],
            [62, 'Arrow function returns by reference.'],
            [63, 'By-reference array item (&$value) is not allowed.'],
            [64, 'By-reference array item (&$value) is not allowed.'],
            [65, 'By-reference array item (&$value) is not allowed.'],
            [82, 'Get hook in class Hooked returns by reference.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', NoReferenceRule::IDENTIFIER, [

        ], self::NS);
    }
}
