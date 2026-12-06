<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Rule;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PhpstanFunctional\Collector\ClosureParameterMutationCollector;
use PhpstanFunctional\Collector\ClosureStructureCollector;
use PhpstanFunctional\Rule\ImmutableParameterClosureRule;
use PhpstanFunctional\Rule\ImmutableParameterRule;
use PhpstanFunctional\Support\ParameterMutationFinder;
use PhpstanFunctional\Support\ScopeFilter;
use PhpstanFunctional\Tests\Support\AssertsRuleErrors;
use PhpstanFunctional\Tests\Support\CompositeRule;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class ImmutableParameterRuleTest extends RuleTestCase
{
    use AssertsRuleErrors;

    private const string FIXTURES = __DIR__ . '/../Fixtures/ImmutableParameter/';
    private const string NS = 'App\Domain\ImmutableParameter\\';

    protected function getRule(): Rule
    {
        return new CompositeRule([
            new ImmutableParameterRule($this->scopeFilter(), $this->finder()),
            new ImmutableParameterClosureRule(),
        ]);
    }

    protected function getCollectors(): array
    {
        return [
            new ClosureStructureCollector($this->scopeFilter()),
            new ClosureParameterMutationCollector($this->scopeFilter(), $this->finder()),
        ];
    }

    /**
     * Direct writes, #[Mutates] calls, by-reference passing and #[Mutable] contract
     * violations in functions and methods, plus the #[Mutable] parameter exemption.
     */
    public function testFunctionsAndMethods(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'parameters.php', ImmutableParameterRule::IDENTIFIER, [
            [51, 'Write to $order->status modifies parameter $order of writes(), which is read-only.'],
            [52, 'Write to $order->status modifies parameter $order of writes(), which is read-only.'],
            [53, 'Write to $order->tags[] modifies parameter $order of writes(), which is read-only.'],
            [54, 'Write to $order->parent->status modifies parameter $order of writes(), which is read-only.'],
            [55, 'Write to $order->status modifies parameter $order of writes(), which is read-only.'],
            [56, 'unset($order->tags[...]) modifies parameter $order of writes(), which is read-only.'],
            [57, 'Write to $bag[...] modifies parameter $bag of writes(), which is read-only.'],
            [58, 'Write to $order->status modifies parameter $order of writes(), which is read-only.'],
            [68, 'Call to #[Mutates] method Order::touch() modifies parameter $order of calls(), which is read-only.'],
            [69, 'Call to #[Mutates] method Cancellable::cancel() modifies parameter $order of calls(), which is read-only.'],
            [70, 'Call to #[Mutates] method Cancellable::cancel() modifies parameter $cancellable of calls(), which is read-only.'],
            [71, 'Call to #[Mutates] method Order::touch() modifies parameter $maybe of calls(), which is read-only.'],
            [72, 'Call to #[Mutates] method Order::touch() modifies parameter $union of calls(), which is read-only.'],
            [73, 'Call to #[Mutates] method Order::touch() modifies parameter $order of calls(), which is read-only.'],
            [86, 'Passing $items by reference to parameter &$array of sort() modifies parameter $items of byReference(), which is read-only.'],
            [87, 'Passing $order->tags by reference to parameter &$array of array_push() modifies parameter $order of byReference(), which is read-only.'],
            [88, 'Passing $more by reference to parameter &$matches of preg_match() modifies parameter $more of byReference(), which is read-only.'],
            [89, 'Passing $items by reference to parameter &$array of sort() modifies parameter $items of byReference(), which is read-only.'],
            [104, 'Passing $order to #[Mutable] parameter $order of cancelOrder() modifies parameter $order of passesReadOnly(), which is read-only.'],
            [105, 'Passing $order to #[Mutable] parameter $order of cancelOrder() modifies parameter $order of passesReadOnly(), which is read-only.'],
            [130, 'Call to #[Mutates] method Order::touch() modifies parameter $other of Service::__construct(), which is read-only.'],
            [135, 'Call to #[Mutates] method Order::touch() modifies parameter $order of Service::handle(), which is read-only.'],
            [138, 'Passing $order to #[Mutable] parameter $order of Service::helper() modifies parameter $order of Service::handle(), which is read-only.'],
            [139, 'Passing $order to #[Mutable] parameter $order of Command::__construct() modifies parameter $order of Service::handle(), which is read-only.'],
            [140, 'Passing $order to #[Mutable] parameter $order of Service::mutate() modifies parameter $order of Service::handle(), which is read-only.'],
            // Closures and arrow functions (ImmutableParameterClosureRule via collectors).
            [162, 'Call to #[Mutates] method Order::touch() modifies parameter $o of a closure, which is read-only.'],
            [167, 'Call to #[Mutates] method Order::touch() modifies parameter $o of an arrow function, which is read-only.'],
            [169, 'Call to #[Mutates] method Order::touch() inside a closure modifies parameter $order of closures(); closures do not inherit #[Mutable].'],
            [171, 'Call to #[Mutates] method Order::touch() inside a closure modifies parameter $mutable of closures(); closures do not inherit #[Mutable].'],
            [177, 'Call to #[Mutates] method Order::touch() modifies parameter $order of a closure, which is read-only.'],
            [180, 'Write to $order->status inside a closure modifies parameter $order of closures(); closures do not inherit #[Mutable].'],
            [182, 'Call to #[Mutates] method Order::touch() modifies parameter $o of an arrow function, which is read-only.'],
        ], self::NS);
    }

    public function testPropertyHookParameter(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'hooks.php', ImmutableParameterRule::IDENTIFIER, [
            [19, 'Call to #[Mutates] method Item::stamp() modifies parameter $value of Holder::$item::set, which is read-only.'],
        ], self::NS . 'Hooks\\');
    }

    public function testOutOfScopeNamespaceIsIgnored(): void
    {
        $this->assertRuleErrors(self::FIXTURES . 'out-of-scope.php', ImmutableParameterRule::IDENTIFIER, []);
    }

    private function scopeFilter(): ScopeFilter
    {
        return new ScopeFilter(['App\Domain'], [], [], __DIR__);
    }

    private function finder(): ParameterMutationFinder
    {
        return new ParameterMutationFinder($this->createReflectionProvider());
    }
}
