<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Support;

/**
 * Reads `// E` / `// Ex2` markers from a fixture: line => expected error count.
 * Used to cross-check that the explicit expectation lists in the tests and the
 * fixture annotations agree, so a fixture edit cannot silently drift.
 */
final class MarkerCheck
{
    /**
     * @return array<int, int>
     */
    public static function expectedCounts(string $file): array
    {
        $counts = [];
        foreach ((array) file($file) as $index => $line) {
            if (preg_match('~//\s*E(?:x(\d+))?\b~', (string) $line, $m) === 1) {
                $counts[$index + 1] = isset($m[1]) ? (int) $m[1] : 1;
            }
        }
        ksort($counts);

        return $counts;
    }
}
