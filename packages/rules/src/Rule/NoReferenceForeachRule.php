<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noReference — `foreach ($xs as &$v)`, `foreach ($xs as $k => &$v)` and
 * by-reference destructuring in the loop variable (`foreach ($xs as [&$a, $b])`;
 * PHPStan does not dispatch those ArrayItem nodes separately, verified).
 *
 * @implements Rule<Foreach_>
 */
final readonly class NoReferenceForeachRule implements Rule
{
    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return Foreach_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        if ($node->byRef) {
            return [self::error($node->valueVar->getStartLine())];
        }

        return self::destructuringErrors($node->valueVar);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function destructuringErrors(Expr $var): array
    {
        if (!$var instanceof Expr\List_ && !$var instanceof Expr\Array_) {
            return [];
        }

        $errors = [];
        foreach ($var->items as $item) {
            if ($item === null) {
                continue;
            }
            if ($item->byRef) {
                $errors[] = self::error($item->getStartLine());
            }
            $errors = [...$errors, ...self::destructuringErrors($item->value)];
        }

        return $errors;
    }

    private static function error(int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message('foreach by reference (&$value) is not allowed.')
            ->identifier(NoReferenceRule::IDENTIFIER)
            ->line($line)
            ->tip('Build a new array (e.g. array_map) instead of modifying elements in place.')
            ->build();
    }
}
