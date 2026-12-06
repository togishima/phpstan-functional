<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Support\ScopeFilter;

/**
 * functional.noSetter — public/protected methods named like a setter, plus `__set`.
 *
 * A setter name is `set` followed by an uppercase letter (camelCase word boundary).
 * PHP method names are case-insensitive, so the `set` prefix is compared
 * case-insensitively (`setName`, `SetName`, `SETName`), while the boundary letter must
 * be uppercase so `setup`, `settings` and `set` are not setters. `set_name` is not
 * matched. Private methods are exempt; `__set` is always reported because it makes
 * every undeclared property writable. #[Mutates] does not exempt a setter.
 *
 * @implements Rule<InClassMethodNode>
 */
final readonly class NoSetterRule implements Rule
{
    public const string IDENTIFIER = 'functional.noSetter';

    public function __construct(
        private ScopeFilter $scopeFilter,
    ) {}

    public function getNodeType(): string
    {
        return InClassMethodNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->scopeFilter->isInScope($scope->getNamespace(), $scope->getFile())) {
            return [];
        }

        $method = $node->getMethodReflection();
        $name = $method->getName();
        $classReflection = $node->getClassReflection();
        $where = sprintf('%s::%s()', $classReflection->isAnonymous() ? 'class@anonymous' : $classReflection->getDisplayName(), $name);

        if (strcasecmp($name, '__set') === 0) {
            return [
                RuleErrorBuilder::message(sprintf('Magic method %s makes arbitrary properties writable and is not allowed.', $where))
                    ->identifier(self::IDENTIFIER)
                    ->tip('Declare the properties and change them through intention-revealing methods.')
                    ->build(),
            ];
        }

        if ($method->isPrivate() || !self::isSetterName($name)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf('Method %s is a setter; public and protected setters are not allowed.', $where))
                ->identifier(self::IDENTIFIER)
                ->tip(sprintf('Return a modified copy (e.g. with%s()) or name the state transition after its intent.', substr($name, 3)))
                ->build(),
        ];
    }

    public static function isSetterName(string $name): bool
    {
        return preg_match('/^[sS][eE][tT][A-Z]/', $name) === 1;
    }
}
