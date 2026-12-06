<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * P3 Probe 3 (test-only, not shipped): exercises CollectedDataNode cross-file
 * call-graph propagation, cycle termination, interface override mismatches,
 * dynamic calls, and CollectedDataNode::isOnlyFilesAnalysis().
 *
 * @implements Rule<CollectedDataNode>
 */
final class CallGraphProbeRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $onlyFiles = $node->isOnlyFilesAnalysis();

        /** @var array<string, array{file: string, line: int, hasMutates: bool, overridesWithoutMutates: list<string>}> $methods */
        $methods = [];
        /** @var array<string, list<array{callee: string, line: int, file: string, calleeHasMutates: bool, calleeIsInterface: bool}>> $edges */
        $edges = [];
        /** @var array<string, list<array{file: string, line: int}>> $nestedWrites */
        $nestedWrites = [];
        /** @var list<array{kind: string, id: string, file: string, line: int}> $dynamics */
        $dynamics = [];

        $firstFile = null;
        foreach ($node->get(CallGraphProbeCollector::class) as $file => $perNode) {
            $firstFile ??= $file;
            foreach ($perNode as $events) {
                foreach ($events as $event) {
                    if ($event['kind'] === 'method') {
                        $methods[$event['id']] = [
                            'file' => $file,
                            'line' => $event['line'],
                            'hasMutates' => $event['hasMutates'],
                            'overridesWithoutMutates' => $event['overridesWithoutMutates'],
                        ];
                    } elseif ($event['kind'] === 'call') {
                        $edges[$event['id']][] = [
                            'callee' => $event['callee'],
                            'line' => $event['line'],
                            'file' => $file,
                            'calleeHasMutates' => $event['calleeHasMutates'],
                            'calleeIsInterface' => $event['calleeIsInterface'],
                        ];
                    } elseif ($event['kind'] === 'nested_write') {
                        $nestedWrites[$event['id']][] = ['file' => $file, 'line' => $event['line']];
                    } else {
                        $dynamics[] = [
                            'kind' => $event['kind'],
                            'id' => $event['id'],
                            'file' => $file,
                            'line' => $event['line'],
                        ];
                    }
                }
            }
        }

        // Fixed-point propagation: chains[methodId] = shortest mutation chain to a mutating root.
        /** @var array<string, list<string>> $chains */
        $chains = [];
        foreach ($methods as $id => $meta) {
            if ($meta['hasMutates']) {
                $chains[$id] = [$id];
            }
        }
        foreach ($nestedWrites as $id => $_writes) {
            $chains[$id] ??= [$id . '(nested-write)'];
        }

        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($edges as $caller => $calls) {
                if (isset($chains[$caller])) {
                    continue;
                }
                foreach ($calls as $call) {
                    $callee = $call['callee'];
                    if ($call['calleeHasMutates'] && !isset($chains[$callee])) {
                        $chains[$callee] = [$callee];
                    }
                    if (isset($chains[$callee])) {
                        $chains[$caller] = [$caller, ...$chains[$callee]];
                        $changed = true;
                        break;
                    }
                }
            }
        }

        $errors = [];

        if ($firstFile !== null) {
            $errors[] = RuleErrorBuilder::message(sprintf('onlyFiles=%s', $onlyFiles ? 'yes' : 'no'))
                ->identifier('probe.callgraph')
                ->file($firstFile)
                ->line(1)
                ->build();
        }

        foreach ($methods as $id => $meta) {
            foreach ($meta['overridesWithoutMutates'] as $ancestorMethod) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'override_adds_mutates %s overrides %s',
                    $id,
                    $ancestorMethod,
                ))->identifier('probe.callgraph')->file($meta['file'])->line($meta['line'])->build();
            }

            if ($meta['hasMutates']) {
                continue;
            }

            if (isset($nestedWrites[$id])) {
                foreach ($nestedWrites[$id] as $write) {
                    $errors[] = RuleErrorBuilder::message(sprintf('nested_write %s', $id))
                        ->identifier('probe.callgraph')->file($write['file'])->line($write['line'])->build();
                }
            }

            foreach ($edges[$id] ?? [] as $call) {
                $callee = $call['callee'];
                if (isset($chains[$callee])) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'transitive_mutation %s via %s',
                        $id,
                        implode(' -> ', $chains[$callee]),
                    ))->identifier('probe.callgraph')->file($call['file'])->line($call['line'])->build();
                } elseif ($call['calleeIsInterface']) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'interface_call_unmarked %s -> %s',
                        $id,
                        $callee,
                    ))->identifier('probe.callgraph')->file($call['file'])->line($call['line'])->build();
                }
            }
        }

        foreach ($dynamics as $dyn) {
            $errors[] = RuleErrorBuilder::message(sprintf('%s %s', $dyn['kind'], $dyn['id']))
                ->identifier('probe.callgraph')->file($dyn['file'])->line($dyn['line'])->build();
        }

        return $errors;
    }
}
