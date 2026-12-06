<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\FunctionParameters;
use PhpstanFunctional\Support\ParameterMutationFinder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.immutableParameter — parameters of functions, methods and property hooks are
 * read-only unless they carry #[Mutable] (design §6.2). See ParameterMutationFinder for
 * what counts as a modification.
 *
 * This class handles code directly in a named function. Code inside closures and arrow
 * functions is handled by ImmutableParameterClosureRule, because PHPStan's public
 * reflection exposes no attributes for closure parameters: the closures' parameter
 * declarations and the candidate modifications are gathered by collectors and joined
 * there. Closures never inherit a #[Mutable] of the enclosing function's parameter.
 *
 * The analysis is name-based: a parameter variable that is reassigned (`$order = clone
 * $order;`) is still treated as the parameter.
 *
 * @implements Rule<Node>
 */
final readonly class ImmutableParameterRule implements Rule
{
    public const string IDENTIFIER = 'functional.immutableParameter';

    public function __construct(
        private ScopeFilter $scopeFilter,
        private ParameterMutationFinder $finder,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($scope->isInAnonymousFunction() || $scope->getFunction() === null) {
            return [];
        }

        $mutations = $this->finder->find($node, $scope);
        if ($mutations === [] || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $parameters = FunctionParameters::of($scope);
        $errors = [];
        foreach ($mutations as $mutation) {
            $parameter = $parameters[$mutation->variable] ?? null;
            if ($parameter === null || FunctionParameters::isMutable($parameter)) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf(
                '%s modifies parameter $%s of %s, which is read-only.',
                $mutation->what,
                $mutation->variable,
                FunctionParameters::describe($scope),
            ))
                ->identifier(self::IDENTIFIER)
                ->line($mutation->node->getStartLine())
                ->tip($mutation->kind->tip())
                ->build();
        }

        return $errors;
    }
}
