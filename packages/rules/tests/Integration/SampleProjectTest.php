<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end runs of the real phpstan binary against tests/Integration/sample-project
 * (design §10): recommended preset, per-rule switches, ignoreErrors and baseline
 * coexistence. Temporary configs are written to a fresh temp directory per test and
 * include the sample project's config by absolute path.
 */
final class SampleProjectTest extends TestCase
{
    private const string PACKAGE_ROOT = __DIR__ . '/../..';
    private const string PROJECT = __DIR__ . '/sample-project';

    /** Expected legacy diagnostics under presets/recommended.neon: [line, identifier]. */
    private const array LEGACY = [
        [12, 'functional.mutableStaticState'],
        [15, 'functional.requireReadonly'],
        // PHPStan core reports the missing constructor argument of the attribute itself;
        // invalidMutable reports the same defect in contract terms (documented overlap).
        [17, 'arguments.count'],
        [18, 'functional.invalidMutable'],
        [23, 'functional.noSetter'],
        [25, 'functional.explicitMutation'],
        [30, 'functional.explicitMutation'],
        [31, 'functional.explicitMutation'],
        [42, 'functional.noReference'],
        [44, 'functional.noReference'],
    ];

    private const array RULES = [
        'requireReadonly',
        'invalidMutable',
        'explicitMutation',
        'noSetter',
        'noReference',
        'mutableStaticState',
    ];

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/phpstan-functional-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->tmp));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tmp);
    }

    public function testRecommendedPresetCleanDomainAndLegacy(): void
    {
        [$exitCode, $errors] = $this->analyse($this->config(''));

        self::assertSame(1, $exitCode);
        self::assertSame([], $this->errorsIn($errors, 'src/Domain/'), 'Clean domain code must pass every rule');
        self::assertSame(self::LEGACY, $this->errorsIn($errors, 'src/Legacy/Cart.php'));
    }

    public function testRecommendedPresetEnablesEveryMvpRule(): void
    {
        [, $errors] = $this->analyse($this->config(''));

        $identifiers = array_values(array_unique(array_filter(
            array_column($errors, 2),
            static fn (string $id): bool => str_starts_with($id, 'functional.'),
        )));
        sort($identifiers);
        $expected = array_map(static fn (string $rule): string => 'functional.' . $rule, self::RULES);
        sort($expected);

        self::assertSame($expected, $identifiers);
    }

    #[DataProvider('rules')]
    public function testEachRuleCanBeDisabled(string $rule): void
    {
        [, $errors] = $this->analyse($this->config(<<<NEON
            parameters:
                functional:
                    rules:
                        {$rule}: false
            NEON));

        self::assertSame(self::legacyWithout('functional.' . $rule), $this->errorsIn($errors, 'src/Legacy/Cart.php'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rules(): iterable
    {
        foreach (self::RULES as $rule) {
            yield $rule => [$rule];
        }
    }

    public function testServicesNeonAloneEnablesNoRule(): void
    {
        $config = $this->tmp . '/services-only.neon';
        file_put_contents($config, sprintf(
            "includes:\n    - %s\nparameters:\n    level: 8\n    paths:\n        - %s\n",
            realpath(self::PACKAGE_ROOT . '/config/services.neon'),
            realpath(self::PROJECT . '/src'),
        ));

        [$exitCode, $errors] = $this->analyse($config);

        self::assertSame(1, $exitCode);
        self::assertSame([['src/Legacy/Cart.php', 17, 'arguments.count']], $errors);
    }

    public function testMutableMustBePrivateCanBeSwitchedOff(): void
    {
        // The recommended preset turns it on; P0 behaviour is available by switching it off.
        $extra = $this->tmp . '/Extra.php';
        file_put_contents($extra, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            use PhpstanFunctional\Attribute\Mutable;

            final class Extra
            {
                #[Mutable(reason: 'Public mutable storage')]
                public int $value = 0;
            }
            PHP);

        $paths = "    paths:\n        - {$extra}\n";
        [, $on] = $this->analyse($this->config("parameters:\n{$paths}"));
        [, $off] = $this->analyse($this->config("parameters:\n{$paths}    functional:\n        mutableMustBePrivate: false\n"));

        self::assertContains([$extra, 12, 'functional.requireReadonly'], $on);
        self::assertNotContains([$extra, 12, 'functional.requireReadonly'], $off);
    }

    /**
     * A Shop\Domain class that triggers both P2 rules: line 10 (known mutable property type),
     * line 11 (unknown type, reported only with reportUnknownTypes) and line 16 (write to a
     * parameter).
     */
    private function p2Sample(): string
    {
        $file = $this->tmp . '/P2Sample.php';
        file_put_contents($file, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            final readonly class P2Sample
            {
                public function __construct(
                    public \DateTime $at,
                    public mixed $any,
                ) {}

                public function touch(\stdClass $box): void
                {
                    $box->value = 1;
                }
            }
            PHP);

        return $file;
    }

    /**
     * A standalone config like a user's: only presets/strict.neon is included (it includes
     * recommended itself), the sample project's sources and $extraPath are analysed.
     *
     * @param string $functional extra lines under `parameters.functional` (8-space indented)
     */
    private function strictConfig(string $extraPath, string $functional = ''): string
    {
        $file = $this->tmp . '/strict-' . bin2hex(random_bytes(4)) . '.neon';
        file_put_contents($file, sprintf(
            "includes:\n    - %s\nparameters:\n    level: 8\n    paths:\n        - %s\n        - %s\n    functional:\n        includeNamespaces:\n            - 'Shop'\n%s",
            realpath(self::PACKAGE_ROOT . '/presets/strict.neon'),
            realpath(self::PROJECT . '/src'),
            $extraPath,
            $functional,
        ));

        return $file;
    }

    public function testRecommendedPresetDoesNotEnableP2Rules(): void
    {
        $file = $this->p2Sample();
        [, $errors] = $this->analyse($this->config("parameters:\n    paths:\n        - {$file}\n"));

        self::assertSame([], array_values(array_filter(
            $errors,
            static fn (array $e): bool => $e[0] === $file && in_array($e[2], ['functional.noMutablePropertyType', 'functional.immutableParameter'], true),
        )));
    }

    public function testStrictPresetEnablesP2Rules(): void
    {
        $file = $this->p2Sample();

        [, $errors] = $this->analyse($this->strictConfig($file));
        self::assertContains([$file, 10, 'functional.noMutablePropertyType'], $errors);
        self::assertContains([$file, 11, 'functional.noMutablePropertyType'], $errors, 'strict reports unknown types');
        self::assertContains([$file, 16, 'functional.immutableParameter'], $errors);
        // Strict includes recommended: the MVP rules still run on the sample project.
        self::assertSame(self::LEGACY, $this->errorsIn($errors, 'src/Legacy/Cart.php'));
        self::assertSame([], $this->errorsIn($errors, 'src/Domain/'));

        [, $noUnknown] = $this->analyse($this->strictConfig($file, "        reportUnknownTypes: false\n"));
        self::assertContains([$file, 10, 'functional.noMutablePropertyType'], $noUnknown);
        self::assertNotContains([$file, 11, 'functional.noMutablePropertyType'], $noUnknown, 'fail-open when reportUnknownTypes is off');

        [, $noParams] = $this->analyse($this->strictConfig($file, "        rules:\n            immutableParameter: false\n"));
        self::assertNotContains([$file, 16, 'functional.immutableParameter'], $noParams);
        self::assertContains([$file, 10, 'functional.noMutablePropertyType'], $noParams);
    }

    public function testConfiguredMutableTypesAreAppliedFromNeon(): void
    {
        $file = $this->tmp . '/Registry.php';
        file_put_contents($file, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            final class Registry {}

            final class Holder
            {
                public function __construct(
                    public readonly Registry $registry,
                ) {}
            }
            PHP);

        [, $without] = $this->analyse($this->strictConfig($file));
        self::assertNotContains([$file, 12, 'functional.noMutablePropertyType'], $without, 'Registry is final without state: immutable by evidence');

        [, $with] = $this->analyse($this->strictConfig($file, "        mutableTypes:\n            - 'Shop\\Domain\\Registry'\n"));
        self::assertContains([$file, 12, 'functional.noMutablePropertyType'], $with);

        [, $immutable] = $this->analyse($this->strictConfig($file, "        immutableTypes:\n            - 'DateTime'\n"));
        self::assertNotContains([$file, 12, 'functional.noMutablePropertyType'], $immutable);
    }

    public function testIgnoreErrorsByIdentifier(): void
    {
        [, $errors] = $this->analyse($this->config(<<<'NEON'
            parameters:
                ignoreErrors:
                    -
                        identifier: functional.noReference
                        path: */src/Legacy/*
            NEON));

        self::assertSame(self::legacyWithout('functional.noReference'), $this->errorsIn($errors, 'src/Legacy/Cart.php'));
    }

    public function testBaselineCoexistence(): void
    {
        $base = $this->config('');
        $baseline = $this->tmp . '/phpstan-baseline.neon';

        [$generateExit] = $this->analyse($base, ['--generate-baseline=' . $baseline]);
        self::assertSame(0, $generateExit);
        self::assertFileExists($baseline);
        self::assertStringContainsString('functional.explicitMutation', (string) file_get_contents($baseline));

        // Re-run with the baseline: every existing violation is absorbed.
        $withBaseline = $this->config('', [$baseline]);
        [$exitCode, $errors] = $this->analyse($withBaseline);
        self::assertSame(0, $exitCode);
        self::assertSame([], $errors);

        // A new violation is still reported (new code does not get a free pass).
        mkdir($this->tmp . '/new');
        file_put_contents($this->tmp . '/new/Fresh.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            final class Fresh
            {
                public function setName(string $name): void {}
            }
            PHP);
        $withNewCode = $this->config("parameters:\n    paths:\n        - {$this->tmp}/new\n", [$baseline]);
        [$exitCode, $errors] = $this->analyse($withNewCode);
        self::assertSame(1, $exitCode);
        self::assertSame([[$this->tmp . '/new/Fresh.php', 9, 'functional.noSetter']], $errors);
    }

    /**
     * Writes a config that includes the sample project's phpstan.neon (plus $includes) and $extra.
     *
     * @param list<string> $includes
     */
    private function config(string $extra, array $includes = []): string
    {
        $file = $this->tmp . '/phpstan-' . bin2hex(random_bytes(4)) . '.neon';
        $lines = array_map(
            static fn (string $path): string => '    - ' . $path,
            [(string) realpath(self::PROJECT . '/phpstan.neon'), ...$includes],
        );
        file_put_contents($file, "includes:\n" . implode("\n", $lines) . "\n" . $extra . "\n");

        return $file;
    }

    /**
     * @param list<string> $extraArguments
     * @return array{int, list<array{string, int, string}>}
     */
    private function analyse(string $config, array $extraArguments = []): array
    {
        $command = [
            PHP_BINARY,
            self::PACKAGE_ROOT . '/vendor/bin/phpstan',
            'analyse',
            '--no-progress',
            '--error-format=json',
            '--configuration=' . $config,
            '--memory-limit=512M',
            ...$extraArguments,
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, realpath(self::PACKAGE_ROOT) ?: null);
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $json = null;
        foreach (explode("\n", $stdout) as $line) {
            if (str_starts_with($line, '{')) {
                $json = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        }
        if ($extraArguments !== []) {
            return [$exitCode, []];
        }
        self::assertIsArray($json, $stdout . $stderr);
        self::assertSame([], $json['errors'] ?? null, $stderr);
        self::assertIsArray($json['files'] ?? null);

        $prefix = realpath(self::PROJECT) . '/';
        $errors = [];
        foreach ($json['files'] as $file => $data) {
            self::assertIsArray($data);
            self::assertIsArray($data['messages'] ?? null);
            foreach ($data['messages'] as $message) {
                self::assertIsArray($message);
                self::assertIsInt($message['line'] ?? null);
                self::assertIsString($message['identifier'] ?? null);
                $errors[] = [str_replace($prefix, '', (string) $file), $message['line'], $message['identifier']];
            }
        }
        sort($errors);

        return [$exitCode, $errors];
    }

    /**
     * @return list<array{int, string}>
     */
    private static function legacyWithout(string $identifier): array
    {
        return array_values(array_filter(self::LEGACY, static fn (array $e): bool => $e[1] !== $identifier));
    }

    /**
     * @param list<array{string, int, string}> $errors
     * @return list<array{int, string}>
     */
    private function errorsIn(array $errors, string $pathPrefix): array
    {
        $selected = [];
        foreach ($errors as [$file, $line, $identifier]) {
            if (str_starts_with($file, $pathPrefix)) {
                $selected[] = [$line, $identifier];
            }
        }

        return $selected;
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
