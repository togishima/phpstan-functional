<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Probe;

use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * P3 Probe 3: locks down multi-file Collector + Rule<CollectedDataNode> behavior,
 * 1-hop and 2-hop cross-file propagation, mutual cycle termination, interface
 * override mismatch detection, dynamic call visibility, and isOnlyFilesAnalysis().
 *
 * @extends RuleTestCase<CallGraphProbeRule>
 */
final class CallGraphProbeTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/Probe/CallGraph/';

    /** @var list<array{string, int, string}> */
    private const array EXPECTED = [
        ['Mid.php', 17, 'transitive_mutation Probe\\CallGraph\\Mid::step via Probe\\CallGraph\\Leaf::mutate'],
        ['Mid.php', 22, 'nested_write Probe\\CallGraph\\Mid::nestedWrite'],
        ['Repo.php', 1, 'onlyFiles=no'],
        ['Repo.php', 20, 'override_adds_mutates Probe\\CallGraph\\InMemoryRepo::save overrides Probe\\CallGraph\\Repo::save'],
        ['Top.php', 15, 'transitive_mutation Probe\\CallGraph\\Top::entry via Probe\\CallGraph\\Mid::step -> Probe\\CallGraph\\Leaf::mutate'],
        ['Top.php', 25, 'interface_call_unmarked Probe\\CallGraph\\Top::viaInterface -> Probe\\CallGraph\\Repo::save'],
        ['Top.php', 30, 'dynamic_method Probe\\CallGraph\\Top::dynamicCalls'],
        ['Top.php', 31, 'dynamic_callable Probe\\CallGraph\\Top::dynamicCalls'],
    ];

    protected function getRule(): Rule
    {
        return new CallGraphProbeRule();
    }

    protected function getCollectors(): array
    {
        return [new CallGraphProbeCollector()];
    }

    public function testMultiFileCallGraph(): void
    {
        $actual = array_map(
            static fn (Error $error): array => [
                basename((string) $error->getFile()),
                (int) $error->getLine(),
                $error->getMessage(),
            ],
            $this->gatherAnalyserErrors([
                self::FIXTURES . 'Repo.php',
                self::FIXTURES . 'Leaf.php',
                self::FIXTURES . 'Mid.php',
                self::FIXTURES . 'Top.php',
            ]),
        );
        $expected = self::EXPECTED;
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }
}
