<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Support;

use PHPStan\Analyser\Error;

/**
 * Exact assertion of (line, identifier, message) for RuleTestCase subclasses,
 * plus a cross-check against the fixture's `// E` markers.
 */
trait AssertsRuleErrors
{
    /**
     * @param list<array{int, string}> $expected
     * @param string $stripNamespace namespace prefix removed from actual messages to keep expectations readable
     */
    private function assertRuleErrors(string $file, string $identifier, array $expected, string $stripNamespace = '', bool $checkMarkers = true): void
    {
        $actual = array_map(
            static fn (Error $error): array => [
                $error->getLine(),
                $error->getIdentifier(),
                $stripNamespace === '' ? $error->getMessage() : str_replace($stripNamespace, '', $error->getMessage()),
            ],
            $this->gatherAnalyserErrors([$file]),
        );
        $expectedFull = array_map(static fn (array $e): array => [$e[0], $identifier, $e[1]], $expected);
        sort($actual);
        sort($expectedFull);

        self::assertSame($expectedFull, $actual);

        if ($checkMarkers) {
            $perLine = [];
            foreach ($expected as [$line]) {
                $perLine[$line] = ($perLine[$line] ?? 0) + 1;
            }
            ksort($perLine);
            self::assertSame(MarkerCheck::expectedCounts($file), $perLine, 'Expectations disagree with // E markers in ' . basename($file));
        }
    }
}
