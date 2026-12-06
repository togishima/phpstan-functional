<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Rule\ExplicitMutationForeachRule;
use PhpstanFunctional\Rule\ExplicitMutationRule;
use PhpstanFunctional\Rule\ExplicitMutationUnsetRule;
use PhpstanFunctional\Support\ExplicitMutationChecker;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class ExplicitMutationRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/ExplicitMutation/';
    private const string NS = 'App\Domain\ExplicitMutation\\';

    protected function getRule(): Rule
    {
        $checker = new ExplicitMutationChecker(new ScopeFilter(['App\Domain'], [], [], __DIR__));

        return new CompositeRule([
            new ExplicitMutationRule($checker),
            new ExplicitMutationUnsetRule($checker),
            new ExplicitMutationForeachRule($checker),
        ]);
    }

    /**
     * Every §5.2 write form, the constructor/Mutates/Mutable exemptions, closures,
     * dynamic names, __clone, anonymous classes, inheritance, readonly delegation and
     * the documented out-of-scope writes (which must stay silent).
     */
    public function testWriteForms(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'forms.php', ExplicitMutationRule::IDENTIFIER, [
            [53, 'Mutation of $this->count inside a closure in Counter::__construct() is not allowed.'],
            [59, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [60, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [61, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [62, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [63, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [64, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [65, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [66, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [67, 'Mutation of $this->text requires #[Mutates] on Counter::allForms().'],
            [68, 'Mutation of $this->maybe requires #[Mutates] on Counter::allForms().'],
            [69, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [70, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [71, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [72, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [73, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [74, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [75, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [76, 'Mutation of $this->count requires #[Mutates] on Counter::allForms().'],
            [76, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [77, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [78, 'Mutation of $this->maybe requires #[Mutates] on Counter::allForms().'],
            [79, 'Mutation of $this->items requires #[Mutates] on Counter::allForms().'],
            [79, 'Mutation of $this->text requires #[Mutates] on Counter::allForms().'],
            [80, 'Mutation of $this->x requires #[Mutates] on Counter::allForms().'],
            [80, 'Mutation of $this->y requires #[Mutates] on Counter::allForms().'],
            [81, 'Mutation of $this->x requires #[Mutates] on Counter::allForms().'],
            [81, 'Mutation of $this->y requires #[Mutates] on Counter::allForms().'],
            [82, 'Mutation of $this->x requires #[Mutates] on Counter::allForms().'],
            [82, 'Mutation of $this->y requires #[Mutates] on Counter::allForms().'],
            [83, 'Mutation of $this->x requires #[Mutates] on Counter::allForms().'],
            [85, 'Mutation of $this->x requires #[Mutates] on Counter::allForms().'],
            [85, 'Mutation of $this->y requires #[Mutates] on Counter::allForms().'],
            [102, 'Mutation of $this->plain requires #[Mutable] on property Counter::$plain (Counter::increment() has #[Mutates]).'],
            [103, 'Mutation of $this->undeclared requires #[Mutable] on property Counter::$undeclared (Counter::increment() has #[Mutates]).'],
            [106, 'Mutation of dynamic property $this->{...} in Counter::increment() has an unknown target and cannot be allowed by #[Mutates].'],
            [108, 'Mutation of $this->count inside a closure in Counter::increment() is not allowed.'],
            [110, 'Mutation of $this->count inside a closure in Counter::increment() is not allowed.'],
            [128, 'Mutation of $this->count requires #[Mutates] with a valid reason on Counter::blankReason().'],
            [134, 'Mutation of $this->count requires #[Mutates] with a valid reason on Counter::missingReason().'],
            [140, 'Mutation of $this->count requires #[Mutates] on Counter::foreignAttribute().'],
            [169, 'Mutation of $this->count requires #[Mutates] on Counter::__clone().'],
            [184, 'Mutation of $this->z requires #[Mutates] on class@anonymous::touch().'],
            [206, 'Mutation of $this->inherited requires #[Mutates] on Derived::bumpWithoutMutates().'],
        ], self::NS);
    }

    public function testTraitMethodsAreCheckedPerUsingClass(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'trait.php', ExplicitMutationRule::IDENTIFIER, [
            [23, 'Mutation of $this->events requires #[Mutates] on FirstUser::sneakyRecord().'],
            [23, 'Mutation of $this->events requires #[Mutates] on SecondUser::sneakyRecord().'],
        ], self::NS);
    }

    public function testPhp84PropertyHooks(): void
    {
        // Own backing store from its own set hook is allowed; everything else in hooks is not.
        $this->assertRuleErrors(self::FIXTURES . 'hooks.php', ExplicitMutationRule::IDENTIFIER, [
            [29, 'Mutation of $this->changes requires #[Mutates] on Hooked::$counted::set.'],
            [36, 'Mutation of $this->cache requires #[Mutates] on Hooked::$lazy::get.'],
        ], self::NS);
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', ExplicitMutationRule::IDENTIFIER, []);
    }

    public function testErrorsCarryTips(): void
    {
        foreach ($this->gatherAnalyserErrors([self::FIXTURES . 'forms.php']) as $error) {
            self::assertNotNull($error->getTip(), $error->getMessage());
        }
    }
}
