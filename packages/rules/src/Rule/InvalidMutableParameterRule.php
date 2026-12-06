<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\MutabilityAttributes;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.invalidMutable (parameter side) — #[Mutable] / #[Mutates] on non-promoted
 * parameters of methods, functions, closures, arrow functions and property hooks:
 *
 * - #[Mutable] (allowed since v0.2, design §6.2) without a reason, with a blank reason,
 *   or with a reason that does not resolve to one known string;
 * - #[Mutable] repeated on the same parameter;
 * - #[Mutates] on a parameter (it marks methods).
 *
 * Promoted constructor parameters are properties and are checked by
 * InvalidMutablePropertyRule, so they are skipped here (no double report).
 *
 * Attributes are read from the AST (names are resolved by PHPStan), because PHPStan's
 * reflection of closure parameters has no attributes. The reason is resolved with
 * Scope::getType() on the argument expression, i.e. the same constant-expression
 * rules as for properties.
 *
 * @implements Rule<FunctionLike>
 */
final readonly class InvalidMutableParameterRule implements Rule
{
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

        $errors = [];
        foreach ($node->getParams() as $param) {
            if ($param->isPromoted() || !$param->var instanceof Expr\Variable || !is_string($param->var->name)) {
                continue;
            }

            $mutables = [];
            $subject = null;
            foreach ($param->attrGroups as $attrGroup) {
                foreach ($attrGroup->attrs as $attr) {
                    $name = $attr->name->toString();
                    $subject ??= sprintf('parameter $%s of %s', $param->var->name, NoReferenceRule::describe($node, $scope));
                    if (strcasecmp($name, MutabilityAttributes::MUTATES) === 0) {
                        $errors[] = self::error(
                            sprintf('#[Mutates] is not allowed on %s; it marks methods.', $subject),
                            'Use #[Mutable] on a parameter the function intentionally modifies.',
                            $param,
                        );
                    } elseif (strcasecmp($name, MutabilityAttributes::MUTABLE) === 0) {
                        $mutables[] = $attr;
                    }
                }
            }

            if ($subject === null || $mutables === []) {
                continue;
            }

            if (count($mutables) > 1) {
                $errors[] = self::error(sprintf('#[Mutable] is declared more than once on %s.', $subject), null, $param);
            }

            foreach ($mutables as $mutable) {
                $reason = null;
                foreach ($mutable->args as $position => $arg) {
                    if ($arg->name === null ? $position === 0 : $arg->name->toString() === 'reason') {
                        $reason = $scope->getType($arg->value);
                        break;
                    }
                }
                $error = InvalidMutablePropertyRule::reasonError('#[Mutable]', $subject, MutabilityAttributes::reasonStatusOfType($reason));
                if ($error !== null) {
                    $errors[] = RuleErrorBuilder::message($error->getMessage())
                        ->identifier(InvalidMutablePropertyRule::IDENTIFIER)
                        ->line($param->getStartLine())
                        ->tip("Explain why in a non-empty string: #[Mutable](reason: '...').")
                        ->build();
                }
            }
        }

        return $errors;
    }

    private static function error(string $message, ?string $tip, Node\Param $param): IdentifierRuleError
    {
        $builder = RuleErrorBuilder::message($message)
            ->identifier(InvalidMutablePropertyRule::IDENTIFIER)
            ->line($param->getStartLine());

        return ($tip === null ? $builder : $builder->tip($tip))->build();
    }
}
