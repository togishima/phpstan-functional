<?php

declare(strict_types=1);

namespace PhpstanFunctional\Rule;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PhpstanFunctional\Collector\MutationCollector;

/**
 * functional.hiddenMutation (experimental) — state changes hidden behind calls and child
 * objects (ADR 0002, Narrowed-Go). Reported at the caller, never at the mutation itself:
 *
 * - a call on a `$this`-rooted receiver whose target method mutates, from a method without
 *   #[Mutates] (or from any closure: closures do not inherit #[Mutates]). A method mutates
 *   when it has #[Mutates], writes `$this`-rooted state (outside the constructor and
 *   closures), or calls a method that mutates. The message shows the call chain;
 * - a write through a child object (`$this->child->prop = 1`) under the same condition.
 *
 * Direct `$this->prop` writes stay with functional.explicitMutation, `$param->m()` with
 * functional.immutableParameter, reference assignment with functional.noReference.
 *
 * Whole-program: summaries are propagated over the collected data of every analysed file
 * with a worklist (recursion terminates). When PHPStan analyses only files
 * (CollectedDataNode::isOnlyFilesAnalysis()), each file is decided on its own data alone:
 * edges to methods declared in other files are dropped, so a file's result never depends on
 * which other files were passed.
 *
 * @phpstan-import-type MutationEvent from MutationCollector
 * @phpstan-import-type Site from MutationCollector
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class HiddenMutationRule implements Rule
{
    public const string IDENTIFIER = 'functional.hiddenMutation';

    private const string TIP = "Return a new instance instead, or mark the calling method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] if changing state is intended.";

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $byFile = [];
        foreach ($node->get(MutationCollector::class) as $file => $perNode) {
            $byFile[$file] = array_merge(...$perNode);
        }
        ksort($byFile);

        $partitions = $node->isOnlyFilesAnalysis()
            ? array_map(static fn (array $events): array => [$events], $byFile)
            : [array_values($byFile)];

        $errors = [];
        foreach ($partitions as $files) {
            $errors = [...$errors, ...self::analyse(array_merge(...$files), !$node->isOnlyFilesAnalysis())];
        }
        ksort($errors);

        return array_values($errors);
    }

    /**
     * @param list<MutationEvent> $events
     * @param bool $trustUnseenTargets whether a #[Mutates] target declared outside $events is a seed
     * @return array<string, IdentifierRuleError> keyed by file, position, kind and caller
     */
    private static function analyse(array $events, bool $trustUnseenTargets): array
    {
        $defined = [];
        $display = [];
        $reason = [];
        foreach ($events as $event) {
            if ($event['kind'] === 'method') {
                $defined[$event['key']] = true;
                $display[$event['key']] = $event['display'];
                if ($event['mutates'] && !$event['ctor']) {
                    $reason[$event['key']] = '#[Mutates]';
                }
            }
        }

        $callers = [];
        foreach ($events as $event) {
            if ($event['kind'] === 'method' || !self::propagates($event['site'])) {
                continue;
            }
            $caller = $event['site']['caller'];
            if ($event['kind'] === 'write') {
                $reason[$caller] ??= 'writes ' . $event['site']['what'];
                continue;
            }
            foreach (self::targets($event['targets'], $defined, $trustUnseenTargets) as $target) {
                $display[$target['key']] ??= $target['display'];
                if ($target['mutates'] && !isset($defined[$target['key']])) {
                    $reason[$target['key']] = '#[Mutates]';
                }
                $callers[$target['key']][$caller] = true;
            }
        }

        // Reverse breadth-first search from the seeds: chain[m] is a shortest call chain from
        // m to a seed. Visited methods are never re-queued, so recursion terminates.
        ksort($reason);
        $chain = [];
        $queue = [];
        foreach (array_keys($reason) as $seed) {
            $chain[$seed] = [$seed];
            $queue[] = $seed;
        }
        while ($queue !== []) {
            $callee = array_shift($queue);
            $direct = array_keys($callers[$callee] ?? []);
            sort($direct);
            foreach ($direct as $caller) {
                if (!isset($chain[$caller])) {
                    $chain[$caller] = [$caller, ...$chain[$callee]];
                    $queue[] = $caller;
                }
            }
        }

        $errors = [];
        foreach ($events as $event) {
            if ($event['kind'] === 'method' || !self::needsPermission($event['site'])) {
                continue;
            }
            $site = $event['site'];
            if ($event['kind'] === 'write') {
                if ($event['nested']) {
                    self::keep($errors, self::siteKey($site, 'write'), self::error($site, sprintf('Mutation of %s', $site['what']), "changes another object's state"));
                }
                continue;
            }
            foreach (self::targets($event['targets'], $defined, $trustUnseenTargets) as $target) {
                $path = $chain[$target['key']] ?? null;
                if ($path === null) {
                    continue;
                }
                $seed = $path[count($path) - 1];
                self::keep($errors, self::siteKey($site, 'call'), self::error(
                    $site,
                    sprintf('Call to %s', $site['what']),
                    sprintf(
                        'mutates state through %s (%s)',
                        implode(' -> ', array_map(static fn (string $key): string => $display[$key] ?? $key, $path)),
                        $reason[$seed],
                    ),
                ));
                break;
            }
        }

        return $errors;
    }

    /**
     * Targets that take part in this analysis: in a whole-program run every resolved target
     * (methods declared outside the analysed files count only through #[Mutates]); in a
     * files-only run only methods declared in the same file.
     *
     * @param list<array{key: string, display: string, mutates: bool}> $targets
     * @param array<string, true> $defined
     * @return list<array{key: string, display: string, mutates: bool}>
     */
    private static function targets(array $targets, array $defined, bool $trustUnseenTargets): array
    {
        return $trustUnseenTargets
            ? $targets
            : array_values(array_filter($targets, static fn (array $target): bool => isset($defined[$target['key']])));
    }

    /**
     * Whether the site counts for its method's summary. The constructor initializes state and
     * closures may run later (or never), so neither makes the enclosing method mutate.
     *
     * @param Site $site
     */
    private static function propagates(array $site): bool
    {
        return !$site['closure'] && !$site['ctor'];
    }

    /**
     * @param Site $site
     */
    private static function needsPermission(array $site): bool
    {
        return $site['report'] && ($site['closure'] || (!$site['ctor'] && !$site['callerMutates']));
    }

    /**
     * One error per source node and caller. PHPStan visits both `$a?->m()` and a virtual
     * MethodCall at the same position (in an order that differs between 2.1.18 and 2.4), so
     * the longer message (spelled with `?->`) is kept regardless of order. A trait method is
     * analysed once per using class and gets one error per caller.
     *
     * @param array<string, IdentifierRuleError> $errors
     */
    private static function keep(array &$errors, string $key, IdentifierRuleError $error): void
    {
        if (!isset($errors[$key]) || strlen($error->getMessage()) > strlen($errors[$key]->getMessage())) {
            $errors[$key] = $error;
        }
    }

    /**
     * @param Site $site
     */
    private static function siteKey(array $site, string $kind): string
    {
        return sprintf('%s:%010d:%s:%s', $site['file'], $site['pos'], $kind, $site['caller']);
    }

    /**
     * @param Site $site
     */
    private static function error(array $site, string $subject, string $effect): IdentifierRuleError
    {
        $message = $site['closure']
            ? sprintf('%s inside a closure in %s %s; closures do not inherit #[Mutates].', $subject, $site['where'], $effect)
            : sprintf('%s in %s %s, but %s is not marked #[Mutates].', $subject, $site['where'], $effect, $site['where']);

        return RuleErrorBuilder::message($message)
            ->identifier(self::IDENTIFIER)
            ->file($site['file'])
            ->line($site['line'])
            ->tip(self::TIP)
            ->build();
    }
}
