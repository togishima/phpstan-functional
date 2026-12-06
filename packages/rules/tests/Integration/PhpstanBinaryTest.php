<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Runs the real phpstan binary against tests/Integration/fixture-project, which
 * includes presets/recommended.neon exactly like a user project would.
 *
 * The binary is started from the package root (not the fixture directory) so the
 * relative functional.excludePaths entry is only honoured if it is resolved relative
 * to the config file (expandRelativePaths), not to the working directory.
 */
final class PhpstanBinaryTest extends TestCase
{
    private const string PACKAGE_ROOT = __DIR__ . '/../..';
    private const string PROJECT = __DIR__ . '/fixture-project';

    public function testRecommendedPresetEndToEnd(): void
    {
        [$exitCode, $json] = $this->runPhpstan(self::PROJECT . '/phpstan.neon');

        self::assertSame(1, $exitCode);
        self::assertSame([], $json['errors']);
        self::assertSame([
            ['src/Domain/Counter.php', 11, 'functional.requireReadonly', 'Property App\Domain\Counter::$plain must be readonly or explicitly marked #[Mutable].'],
            ['src/Domain/Counter.php', 17, 'functional.requireReadonly', 'Property App\Domain\Counter::$label must be readonly or explicitly marked #[Mutable].'],
        ], $this->flatten($json));
    }

    public function testSingleBackslashNamespaceSpellingIsEquivalent(): void
    {
        [$exitCode, $json] = $this->runPhpstan(self::PROJECT . '/phpstan-plain-backslash.neon');

        self::assertSame(1, $exitCode);
        self::assertSame(
            [['src/Domain/Counter.php', 11], ['src/Domain/Counter.php', 17]],
            array_map(static fn (array $e): array => [$e[0], $e[1]], $this->flatten($json)),
        );
    }

    public function testSchemaRejectsWrongType(): void
    {
        [$exitCode, , $stderr] = $this->runPhpstan(self::PROJECT . '/phpstan-invalid-type.neon');

        self::assertSame(1, $exitCode);
        // Nette Schema separates path segments with "\u{A0}›\u{A0}"; match on the stable parts.
        self::assertMatchesRegularExpression("~'parameters\\W+functional\\W+includeNamespaces' expects to be list~u", $stderr);
    }

    public function testSchemaRejectsUnknownKey(): void
    {
        [$exitCode, , $stderr] = $this->runPhpstan(self::PROJECT . '/phpstan-unknown-key.neon');

        self::assertSame(1, $exitCode);
        self::assertMatchesRegularExpression("~Unexpected item 'parameters\\W+functional\\W+includeNamespace', did you mean 'includeNamespaces'~u", $stderr);
    }

    public function testSchemaRejectsEmptyIncludeNamespace(): void
    {
        [$exitCode, , $stderr] = $this->runPhpstan(self::PROJECT . '/phpstan-invalid-namespace-empty.neon');

        self::assertSame(1, $exitCode);
        self::assertMatchesRegularExpression("~'parameters\\W+functional\\W+includeNamespaces\\W+0' expects to match pattern.*'' given~u", $stderr);
    }

    public function testSchemaRejectsBackslashOnlyIncludeNamespace(): void
    {
        [$exitCode, , $stderr] = $this->runPhpstan(self::PROJECT . '/phpstan-invalid-namespace-backslash.neon');

        self::assertSame(1, $exitCode);
        self::assertMatchesRegularExpression("~'parameters\\W+functional\\W+includeNamespaces\\W+0' expects to match pattern.*'\\\\\\\\' given~u", $stderr);
    }

    public function testSchemaRejectsBackslashOnlyExcludeNamespace(): void
    {
        [$exitCode, , $stderr] = $this->runPhpstan(self::PROJECT . '/phpstan-invalid-exclude-namespace-backslash.neon');

        self::assertSame(1, $exitCode);
        self::assertMatchesRegularExpression("~'parameters\\W+functional\\W+excludeNamespaces\\W+0' expects to match pattern.*'\\\\' given~u", $stderr);
    }

    /**
     * @return array{int, array<mixed>, string}
     */
    private function runPhpstan(string $config): array
    {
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
        $exitCode = proc_close($process);

        $json = [];
        foreach (explode("\n", $stdout) as $line) {
            if (str_starts_with($line, '{')) {
                $decoded = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                self::assertIsArray($decoded);
                $json = $decoded;
            }
        }

        return [$exitCode, $json, $stderr];
    }

    /**
     * @param array<mixed> $json
     * @return list<array{string, int, string, string}>
     */
    private function flatten(array $json): array
    {
        $prefix = realpath(self::PROJECT) . '/';
        $errors = [];
        self::assertIsArray($json['files'] ?? null);
        foreach ($json['files'] as $file => $data) {
            self::assertIsArray($data);
            self::assertIsArray($data['messages'] ?? null);
            foreach ($data['messages'] as $message) {
                self::assertIsArray($message);
                self::assertIsInt($message['line'] ?? null);
                self::assertIsString($message['identifier'] ?? null);
                self::assertIsString($message['message'] ?? null);
                $errors[] = [str_replace($prefix, '', (string) $file), $message['line'], $message['identifier'], $message['message']];
            }
        }
        sort($errors);

        return $errors;
    }
}
