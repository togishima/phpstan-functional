<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\LocalWrite;
use PhpstanFunctional\Support\LocalWriteFinder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReassignment (experimental) — a local variable or parameter is bound once
 * (design §6.3). This class reports writes to a variable that PHPStan's Scope says is
 * certainly assigned already (`hasVariableType()` is yes): straight-line reassignment,
 * compound assignment, `++`/`--`, array writes and `unset` on the variable, destructuring
 * and foreach targets that overwrite a variable, parameter reassignment, writes to `use`
 * variables in closures, and loop-carried updates (`$acc += $x`).
 *
 * Writes to a variable that is only *maybe* assigned are decided by
 * NoReassignmentPossiblyAssignedRule, because inside loops PHPStan's loop widening also
 * reports fresh per-iteration variables as maybe. Mutually exclusive initialization
 * (if/else, try/catch) is "no" on every branch and therefore allowed.
 *
 * @implements Rule<Node>
 */
final readonly class NoReassignmentRule implements Rule
{
    public const string IDENTIFIER = 'functional.noReassignment';

    public const string TIP = 'Bind a new variable instead; for conditional initialization use if/else, match or a ternary. Suppress a deliberate case with // @phpstan-ignore functional.noReassignment';

    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $writes = LocalWriteFinder::find($node);
        if ($writes === []
            || !LocalWriteFinder::isInFunction($scope)
            || !$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())
        ) {
            return [];
        }

        $errors = [];
        foreach ($writes as $write) {
            $target = LocalWriteFinder::describeTarget($write, $scope);
            if ($target === null || !$scope->hasVariableType($write->variable)->yes()) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(self::message($write, $target, $scope, false))
                ->identifier(self::IDENTIFIER)
                ->line($write->target->getStartLine())
                ->tip(self::TIP)
                ->build();
        }

        return $errors;
    }

    public static function message(LocalWrite $write, string $target, Scope $scope, bool $possibly): string
    {
        return sprintf(
            '%s in %s reassigns %s $%s%s.',
            $write->form->describe($target),
            LocalWriteFinder::where($scope),
            LocalWriteFinder::variableKind($write->variable, $scope),
            $write->variable,
            $possibly ? ', which may already be assigned on another path' : '',
        );
    }
}
