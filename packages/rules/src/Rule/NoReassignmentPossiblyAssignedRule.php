<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Collector\LoopEntryCollector;
use PhpstanFunctional\Collector\PossibleReassignmentCollector;

/**
 * functional.noReassignment (experimental) — writes to a variable that is only *maybe*
 * assigned (ADR 0002, Narrowed-Go). Joins, per file, the candidates of
 * PossibleReassignmentCollector with the loops of LoopEntryCollector that repeat the write
 * (matched by source position), innermost loop first:
 *
 * - variable assigned at the loop's entry: loop-carried, reported;
 * - variable not assigned at the loop's entry: a fresh per-iteration variable whose "maybe"
 *   comes from loop widening, allowed;
 * - maybe assigned at the entry: decided by the next enclosing loop;
 * - no enclosing loop decides: the variable was assigned on some paths before the write
 *   (`if ($c) { $x = 1; } $x = 2;`), reported.
 *
 * Fail-open by design: a variable that first appears inside a loop body is never reported
 * on a maybe-write, even when the maybe comes from a partial `if` inside the same iteration
 * or from carrying the value into the next iteration.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class NoReassignmentPossiblyAssignedRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $loopsByFile = [];
        foreach ($node->get(LoopEntryCollector::class) as $file => $loops) {
            $loopsByFile[$file] = $loops;
        }

        $errors = [];
        foreach ($node->get(PossibleReassignmentCollector::class) as $file => $perNode) {
            foreach ($perNode as $candidates) {
                foreach ($candidates as $candidate) {
                    if (self::isFreshInLoop($candidate['variable'], $candidate['pos'], $loopsByFile[$file] ?? [])) {
                        continue;
                    }
                    $errors[] = RuleErrorBuilder::message($candidate['message'])
                        ->identifier(NoReassignmentRule::IDENTIFIER)
                        ->file($file)
                        ->line($candidate['line'])
                        ->tip(NoReassignmentRule::TIP)
                        ->build();
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array{start: int, end: int, positions: list<int>, entry: array<string, string>}> $loops
     */
    private static function isFreshInLoop(string $variable, int $pos, array $loops): bool
    {
        $repeating = array_values(array_filter(
            $loops,
            static fn (array $loop): bool => in_array($pos, $loop['positions'], true),
        ));
        usort($repeating, static fn (array $a, array $b): int => ($a['end'] - $a['start']) <=> ($b['end'] - $b['start']));

        foreach ($repeating as $loop) {
            $entry = $loop['entry'][$variable] ?? 'maybe';
            if ($entry !== 'maybe') {
                return $entry === 'no';
            }
        }

        return false;
    }
}
