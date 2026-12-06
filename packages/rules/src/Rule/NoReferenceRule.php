<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReference (declarations) — by-reference parameters (`&$x`, `&...$xs`),
 * return-by-reference (`function &f()`, `fn &() =>`, `&get` hooks) and closure
 * by-reference capture (`use (&$x)`) in functions, methods, closures, arrow functions
 * and property hooks.
 *
 * Reference assignment, foreach by reference and reference array items are handled by
 * the sibling NoReference*Rule classes under the same identifier. Calls that pass a
 * variable to a by-reference parameter (`sort($xs)`) are not analysed (design §5.4).
 *
 * @implements Rule<FunctionLike>
 */
final readonly class NoReferenceRule implements Rule
{
    public const string IDENTIFIER = 'functional.noReference';

    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $subject = self::describe($node, $scope);
        $errors = [];

        if ($node->returnsByRef()) {
            $errors[] = RuleErrorBuilder::message(sprintf('%s returns by reference.', ucfirst($subject)))
                ->identifier(self::IDENTIFIER)
                ->tip('Return the value; references hide where data is changed.')
                ->build();
        }

        foreach ($node->getParams() as $param) {
            if (!$param->byRef || !$param->var instanceof Expr\Variable || !is_string($param->var->name)) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf('Parameter &$%s of %s is passed by reference.', $param->var->name, $subject))
                ->identifier(self::IDENTIFIER)
                ->line($param->getStartLine())
                ->tip('Return the new value instead of writing through a reference.')
                ->build();
        }

        if ($node instanceof Expr\Closure) {
            foreach ($node->uses as $use) {
                if (!$use->byRef || !is_string($use->var->name)) {
                    continue;
                }
                $errors[] = RuleErrorBuilder::message(sprintf('Closure captures $%s by reference.', $use->var->name))
                    ->identifier(self::IDENTIFIER)
                    ->line($use->getStartLine())
                    ->tip('Capture by value and return the result from the closure.')
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * e.g. `method App\Order::cancel()`, `function App\f()`, `closure`, `set hook in class App\Order`.
     */
    public static function describe(FunctionLike $node, Scope $scope): string
    {
        $class = $scope->isInClass() ? $scope->getClassReflection() : null;
        $className = $class === null ? '' : ($class->isAnonymous() ? 'class@anonymous' : $class->getDisplayName());

        return match (true) {
            $node instanceof Stmt\ClassMethod => sprintf('method %s::%s()', $className, $node->name->toString()),
            $node instanceof Stmt\Function_ => sprintf('function %s()', $node->namespacedName?->toString() ?? $node->name->toString()),
            $node instanceof Expr\Closure => 'closure',
            $node instanceof Expr\ArrowFunction => 'arrow function',
            $node instanceof Node\PropertyHook => sprintf('%s hook in class %s', $node->name->toString(), $className),
            default => 'function',
        };
    }
}
