<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Collector\ClosureParameterMutationCollector;
use PhpstanFunctional\Collector\ClosureStructureCollector;
use PhpstanFunctional\Support\ParameterMutationKind;

/**
 * functional.immutableParameter inside closures and arrow functions. Joins, per file, the
 * candidates of ClosureParameterMutationCollector with the closures recorded by
 * ClosureStructureCollector (matched by source position):
 *
 * - A parameter of the innermost closure is read-only unless that closure parameter
 *   carries #[Mutable].
 * - A parameter of the enclosing named function, used inside a closure, is reported only
 *   if every closure between the use and the function captures it (`use ($p)`, or an
 *   arrow function, which captures implicitly) and none declares a parameter of the same
 *   name. It is reported even when the function's parameter is #[Mutable]: closures do not
 *   inherit permissions.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class ImmutableParameterClosureRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $closuresByFile = [];
        foreach ($node->get(ClosureStructureCollector::class) as $file => $closures) {
            $closuresByFile[$file] = $closures;
        }

        $errors = [];
        foreach ($node->get(ClosureParameterMutationCollector::class) as $file => $perNode) {
            $closures = $closuresByFile[$file] ?? [];
            foreach ($perNode as $candidates) {
                foreach ($candidates as $candidate) {
                    $error = self::decide($candidate, self::enclosing($closures, $candidate['pos']), $file);
                    if ($error !== null) {
                        $errors[] = $error;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param array{variable: string, kind: string, what: string, line: int, pos: int, own: bool, function: string|null} $candidate
     * @param list<array{start: int, end: int, arrow: bool, params: list<string>, mutable: list<string>, uses: list<string>}> $enclosing innermost first
     */
    private static function decide(array $candidate, array $enclosing, string $file): ?IdentifierRuleError
    {
        $variable = $candidate['variable'];
        $kind = ParameterMutationKind::from($candidate['kind']);

        if ($candidate['own']) {
            $innermost = $enclosing[0] ?? null;
            if ($innermost !== null && in_array($variable, $innermost['mutable'], true)) {
                return null;
            }

            return self::error(
                sprintf(
                    '%s modifies parameter $%s of %s, which is read-only.',
                    $candidate['what'],
                    $variable,
                    $innermost !== null && $innermost['arrow'] ? 'an arrow function' : 'a closure',
                ),
                $kind->tip(),
                $candidate['line'],
                $file,
            );
        }

        foreach ($enclosing as $closure) {
            if (in_array($variable, $closure['params'], true)) {
                // Shadowed by a parameter of an enclosing closure: not the function's parameter.
                return null;
            }
            if (!$closure['arrow'] && !in_array($variable, $closure['uses'], true)) {
                // Not captured: a local variable of the closure.
                return null;
            }
        }

        return self::error(
            sprintf(
                '%s inside a closure modifies parameter $%s of %s; closures do not inherit #[Mutable].',
                $candidate['what'],
                $variable,
                $candidate['function'] ?? 'the enclosing function',
            ),
            "Move the modification out of the closure, or pass the value as a closure parameter marked #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')].",
            $candidate['line'],
            $file,
        );
    }

    /**
     * Closures whose source range contains $pos, innermost first.
     *
     * @param list<array{start: int, end: int, arrow: bool, params: list<string>, mutable: list<string>, uses: list<string>}> $closures
     * @return list<array{start: int, end: int, arrow: bool, params: list<string>, mutable: list<string>, uses: list<string>}>
     */
    private static function enclosing(array $closures, int $pos): array
    {
        $containing = array_values(array_filter(
            $closures,
            static fn (array $closure): bool => $closure['start'] <= $pos && $pos <= $closure['end'],
        ));
        usort($containing, static fn (array $a, array $b): int => ($a['end'] - $a['start']) <=> ($b['end'] - $b['start']));

        return $containing;
    }

    private static function error(string $message, string $tip, int $line, string $file): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier(ImmutableParameterRule::IDENTIFIER)
            ->file($file)
            ->line($line)
            ->tip($tip)
            ->build();
    }
}
