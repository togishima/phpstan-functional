<?php

declare(strict_types=1);

/**
 * Performance smoke (design §10): analyse the generated fixture with and without the
 * extension under identical conditions and report the median wall-clock time.
 *
 *   php bench.php [runs=5] [parallel|single] [preset=recommended]
 *
 * "single" pins PHPStan to one worker process (less scheduling noise on small machines).
 * The preset is any file in presets/ (recommended, strict, experimental).
 *
 * Both variants use the same level, paths, tmpDir layout, parallel settings and PHP
 * binary. The result cache is cleared before every run, so every run is a cold full
 * analysis. Runs are interleaved (without, with, without, ...) to spread drift.
 */

$runs = (int) ($argv[1] ?? 5);
$packageRoot = dirname(__DIR__, 2);
$mode = $argv[2] ?? 'parallel';
$preset = $argv[3] ?? 'recommended';
if (!is_file("{$packageRoot}/presets/{$preset}.neon")) {
    fwrite(STDERR, "Unknown preset: {$preset}\n");
    exit(1);
}
$fixture = $packageRoot . '/build/perf-fixture';
$work = $packageRoot . '/build/perf-work';
@mkdir($work, 0777, true);

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/generate.php') . ' ' . escapeshellarg($fixture), $code);
if ($code !== 0) {
    exit($code);
}

$common = <<<NEON
    parameters:
        level: 8
        paths:
            - {$fixture}
        tmpDir: %s
    NEON . ($mode === 'single' ? "\n    parallel:\n        maximumNumberOfProcesses: 1" : '');

$configs = [
    'without' => sprintf($common, $work . '/tmp-without') . "\n",
    'with' => "includes:\n    - {$packageRoot}/presets/{$preset}.neon\n" . sprintf($common, $work . '/tmp-with') . "\n    functional:\n        includeNamespaces:\n            - 'Perf'\n",
];

$phpstan = $packageRoot . '/vendor/bin/phpstan';
/** @var array{without: list<float>, with: list<float>} $times */
$times = ['without' => [], 'with' => []];
/** @var array<string, int|string> $errorCounts */
$errorCounts = [];

foreach ($configs as $name => $neon) {
    file_put_contents("{$work}/{$name}.neon", $neon);
}

for ($i = 0; $i < $runs; $i++) {
    foreach (array_keys($configs) as $name) {
        $config = "{$work}/{$name}.neon";
        exec(sprintf('%s %s clear-result-cache -c %s -q', escapeshellarg(PHP_BINARY), escapeshellarg($phpstan), escapeshellarg($config)));
        $start = hrtime(true);
        exec(sprintf(
            '%s %s analyse -c %s --no-progress --error-format=json --memory-limit=1G 2>/dev/null',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($phpstan),
            escapeshellarg($config),
        ), $output);
        $times[$name][] = (hrtime(true) - $start) / 1e9;
        $json = json_decode((string) end($output), true);
        $fileErrors = is_array($json) && is_array($json['totals'] ?? null) ? ($json['totals']['file_errors'] ?? null) : null;
        $errorCounts[$name] = is_int($fileErrors) ? $fileErrors : '?';
        $output = [];
    }
}

/**
 * @param list<float> $values
 */
function median(array $values): float
{
    sort($values);
    $mid = intdiv(count($values), 2);

    return count($values) % 2 === 1 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
}

printf("mode=%s preset=%s php=%s\n", $mode, $preset, PHP_VERSION);
foreach ($times as $name => $values) {
    printf("%-8s runs=%s median=%.3fs errors=%s\n", $name, implode(',', array_map(static fn (float $t): string => sprintf('%.3f', $t), $values)), median($values), $errorCounts[$name] ?? '?');
}
$without = median($times['without']);
$with = median($times['with']);
printf("overhead=%.1f%%\n", ($with - $without) / $without * 100);
