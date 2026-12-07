<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * functional.hiddenMutation with the real phpstan binary, because RuleTestCase cannot run a
 * files-only analysis:
 *
 * - off under the recommended and strict presets;
 * - directory analysis (whole program): cross-file and same-file findings;
 * - files-only analysis (CollectedDataNode::isOnlyFilesAnalysis()): cross-file findings are
 *   absent — including a same-file call whose callee only mutates through another file —
 *   while same-file findings are still reported, and the result for a file does not depend
 *   on which other files are passed;
 * - re-runs on a warm result cache give the same errors, once each, and editing the callee
 *   file updates the caller's finding.
 */
final class HiddenMutationSingleFileTest extends TestCase
{
    private const string PACKAGE_ROOT = __DIR__ . '/../..';

    private const string COUNTER = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace Shop\Domain;

        use PhpstanFunctional\Attribute\Mutable;
        use PhpstanFunctional\Attribute\Mutates;

        final class Counter
        {
            #[Mutable(reason: 'Running total')]
            private int $count = 0;

            #[Mutates(reason: 'Count one more')]
            public function increment(): void
            {
                $this->count++;
            }
        }
        PHP;

    private const string WALLET = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace Shop\Domain;

        use PhpstanFunctional\Attribute\Mutable;
        use PhpstanFunctional\Attribute\Mutates;

        final class Wallet
        {
            public function __construct(
                private Counter $counter,
                private Purse $purse,
            ) {}

            public function pay(): void
            {
                $this->counter->increment(); // cross-file
                $this->purse->add(); // same-file call
                $this->purse->coins = 1; // same-file nested write
                $this->purse->relay(); // same-file call, mutation only in another file
            }
        }

        final class Purse
        {
            #[Mutable(reason: 'Coins held')]
            public int $coins = 0;

            public function __construct(
                private Counter $counter,
            ) {}

            #[Mutates(reason: 'Add a coin')]
            public function add(): void
            {
                $this->coins++;
            }

            public function relay(): void
            {
                $this->counter->increment(); // relay cross-file
            }
        }
        PHP;

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/phpstan-functional-hidden-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->tmp . '/src', recursive: true));
        file_put_contents($this->tmp . '/src/Counter.php', self::COUNTER);
        file_put_contents($this->tmp . '/src/Wallet.php', self::WALLET);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
    }

    public function testOffInBothPresets(): void
    {
        foreach (['recommended.neon', 'strict.neon'] as $preset) {
            self::assertSame([], $this->analyse(['src'], '', $preset), $preset);
        }
    }

    public function testDirectoryAnalysisReportsCrossFileAndSameFile(): void
    {
        self::assertSame([
            $this->walletLine('// cross-file'),
            $this->walletLine('// same-file call'),
            $this->walletLine('// same-file nested write'),
            $this->walletLine('// same-file call, mutation only in another file'),
            $this->walletLine('// relay cross-file'),
        ], $this->analyse(['src']));
    }

    public function testFilesOnlyAnalysisSkipsCrossFilePropagation(): void
    {
        $sameFileOnly = [
            $this->walletLine('// same-file call'),
            $this->walletLine('// same-file nested write'),
        ];

        self::assertSame($sameFileOnly, $this->analyse(['src/Wallet.php']));
        // Passing the callee's file too does not change the result for Wallet.php.
        self::assertSame($sameFileOnly, $this->analyse(['src/Wallet.php', 'src/Counter.php']));
    }

    public function testWarmCacheRerunsAndCalleeEdits(): void
    {
        $full = $this->analyse(['src']);
        self::assertCount(5, $full);
        self::assertSame($full, $this->analyse(['src']), 'warm cache, nothing changed');

        $single = $this->analyse(['src/Wallet.php']);
        self::assertCount(2, $single);
        self::assertSame($single, $this->analyse(['src/Wallet.php']), 'warm cache, files only');

        // Make Counter::increment() pure: the cross-file findings must disappear even though
        // Wallet.php itself did not change.
        file_put_contents($this->tmp . '/src/Counter.php', str_replace(
            ["    #[Mutates(reason: 'Count one more')]\n", '$this->count++;'],
            ['', 'return;'],
            self::COUNTER,
        ));
        self::assertSame([
            $this->walletLine('// same-file call'),
            $this->walletLine('// same-file nested write'),
        ], $this->analyse(['src']));
    }

    /**
     * @return array{string, int, string}
     */
    private function walletLine(string $marker): array
    {
        foreach (explode("\n", self::WALLET) as $index => $line) {
            if (str_ends_with($line, $marker)) {
                return ['src/Wallet.php', $index + 1, 'functional.hiddenMutation'];
            }
        }
        self::fail('Marker not found: ' . $marker);
    }

    /**
     * Analyses $paths (relative to the temp project) with a fixed result cache directory.
     * Counter.php is always scanned so that a files-only run can resolve the class.
     *
     * @param list<string> $paths
     * @return list<array{string, int, string}> functional.hiddenMutation errors only
     */
    private function analyse(array $paths, string $enable = "        rules:\n            hiddenMutation: true\n", string $preset = 'recommended.neon'): array
    {
        $config = $this->tmp . '/phpstan-' . bin2hex(random_bytes(4)) . '.neon';
        file_put_contents($config, sprintf(
            "includes:\n    - %s\nparameters:\n    level: 0\n    tmpDir: %s\n    paths:\n%s    scanFiles:\n        - %s\n    functional:\n        includeNamespaces:\n            - 'Shop'\n%s",
            realpath(self::PACKAGE_ROOT . '/presets/' . $preset),
            $this->tmp . '/cache',
            implode('', array_map(fn (string $p): string => '        - ' . $this->tmp . '/' . $p . "\n", $paths)),
            $this->tmp . '/src/Counter.php',
            $enable,
        ));

        $command = [
            PHP_BINARY,
            self::PACKAGE_ROOT . '/vendor/bin/phpstan',
            'analyse',
            '--no-progress',
            '--error-format=json',
            '--configuration=' . $config,
            '--memory-limit=512M',
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, realpath(self::PACKAGE_ROOT) ?: null);
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $json = null;
        foreach (explode("\n", $stdout) as $line) {
            if (str_starts_with($line, '{')) {
                $json = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        }
        self::assertIsArray($json, $stdout . $stderr);
        self::assertSame([], $json['errors'] ?? null, $stderr);
        self::assertIsArray($json['files'] ?? null);

        $errors = [];
        foreach ($json['files'] as $file => $data) {
            self::assertIsArray($data);
            self::assertIsArray($data['messages'] ?? null);
            foreach ($data['messages'] as $message) {
                self::assertIsArray($message);
                self::assertIsInt($message['line'] ?? null);
                self::assertIsString($message['identifier'] ?? null);
                if ($message['identifier'] === 'functional.hiddenMutation') {
                    $errors[] = [str_replace($this->tmp . '/', '', (string) $file), $message['line'], $message['identifier']];
                }
            }
        }
        sort($errors);

        return $errors;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            self::assertInstanceOf(\SplFileInfo::class, $item);
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
