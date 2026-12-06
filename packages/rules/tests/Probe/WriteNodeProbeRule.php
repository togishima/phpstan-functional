<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Reflection\Php\PhpMethodFromParserNodeReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * P0 probe (test-only, not shipped): reports every node a §5.2 explicitMutation rule
 * would care about, together with what the Scope says about where it was found.
 *
 * It also contains a minimal WriteTargetExtractor prototype (rootThisProperty())
 * built only on php-parser nodes and PHPStan @api types, to show the §5.2 approach
 * needs no internal API (the non-@api PropertyAssignNode observation is documented
 * in ADR 0001).
 *
 * Message format:
 *   <NodeKind> target=<$this->prop | other | -> in=<Class::function> closure=<yes|no> trait=<Trait|->
 *   [hook=<prop::get|set>] [function-has-Mutates]
 *
 * @implements Rule<Node>
 */
final class WriteNodeProbeRule implements Rule
{
    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $kind = null;
        $targets = [];

        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignOp || $node instanceof Expr\AssignRef) {
            $kind = $node::class;
            $targets = $this->targetsOfAssignVar($node->var);
        } elseif ($node instanceof Expr\PreInc || $node instanceof Expr\PostInc || $node instanceof Expr\PreDec || $node instanceof Expr\PostDec) {
            $kind = $node::class;
            $targets = [$this->rootThisProperty($node->var)];
        } elseif ($node instanceof Node\Stmt\Unset_) {
            $kind = $node::class;
            $targets = array_map($this->rootThisProperty(...), $node->vars);
        } elseif ($node instanceof ClassPropertyNode) {
            $kind = 'ClassPropertyNode'
                . ($node->isDeclaredInTrait() ? '(inTrait)' : '')
                . ($node->hasHooks() ? '(hooks:' . implode(',', array_map(static fn (Node\PropertyHook $h): string => $h->name->toString(), $node->getHooks())) . ')' : '')
                . ($node->isPromoted() ? '(promoted)' : '');
            $targets = ['$this->' . $node->getName()];
        }

        if ($kind === null) {
            return [];
        }

        $kind = str_replace(['PhpParser\\Node\\Expr\\', 'PhpParser\\Node\\Stmt\\'], '', $kind);
        $function = $scope->getFunction();
        $hook = $function instanceof PhpMethodFromParserNodeReflection && $function->isPropertyHook()
            ? sprintf(' hook=%s::%s', $function->getHookedPropertyName(), $function->getPropertyHookName())
            : '';

        // What an explicitMutation rule would consult: #[Mutates] on Scope::getFunction().
        $mutates = '';
        foreach ($function?->getAttributes() ?? [] as $attribute) {
            if ($attribute->getName() === 'PhpstanFunctional\\Attribute\\Mutates') {
                $mutates = ' function-has-Mutates';
            }
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s target=%s in=%s::%s closure=%s trait=%s%s%s',
                $kind,
                $targets === [] ? '-' : implode(',', $targets),
                $scope->isInClass() ? $scope->getClassReflection()->getName() : '-',
                $scope->getFunctionName() ?? '-',
                $scope->isInAnonymousFunction() ? 'yes' : 'no',
                $scope->getTraitReflection()?->getName() ?? '-',
                $hook,
                $mutates,
            ))->identifier('probe.write')->build(),
        ];
    }

    /**
     * @return list<string>
     */
    private function targetsOfAssignVar(Expr $var): array
    {
        if ($var instanceof Expr\List_ || $var instanceof Expr\Array_) {
            $targets = [];
            foreach ($var->items as $item) {
                if ($item !== null) {
                    $targets = [...$targets, ...$this->targetsOfAssignVar($item->value)];
                }
            }

            return $targets;
        }

        return [$this->rootThisProperty($var)];
    }

    /**
     * WriteTargetExtractor prototype: unwrap array dims down to the root and
     * report it when the root is a property fetch directly on $this.
     */
    private function rootThisProperty(Expr $expr): string
    {
        while ($expr instanceof Expr\ArrayDimFetch) {
            $expr = $expr->var;
        }
        if (!$expr instanceof Expr\PropertyFetch) {
            return 'other';
        }
        if (!$expr->var instanceof Expr\Variable || $expr->var->name !== 'this') {
            return 'nested';
        }

        return $expr->name instanceof Node\Identifier ? '$this->' . $expr->name->toString() : '$this->{dynamic}';
    }
}
