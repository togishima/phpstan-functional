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
        return $this->presetConfig('strict', $extraPath, $functional);
    }

    /**
     * Like strictConfig(), for any preset in presets/.
     *
     * @param string $functional extra lines under `parameters.functional` (8-space indented)
     */
    private function presetConfig(string $preset, string $extraPath, string $functional = ''): string
    {
        $file = $this->tmp . '/' . $preset . '-' . bin2hex(random_bytes(4)) . '.neon';
        file_put_contents($file, sprintf(
            "includes:\n    - %s\nparameters:\n    level: 8\n    paths:\n        - %s\n        - %s\n    functional:\n        includeNamespaces:\n            - 'Shop'\n%s",
            realpath(self::PACKAGE_ROOT . '/presets/' . $preset . '.neon'),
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

    /**
     * Experimental functional.noReassignment (P3): off in recommended and strict, enabled by
     * its switch. Line 10 is reported directly, line 14 through the collectors
     * (maybe-assigned), the loop-local on line 17 is allowed and line 20 is suppressed with
     * PHPStan's native ignore comment.
     */
    public function testNoReassignmentIsOffInPresetsAndCanBeEnabled(): void
    {
        $file = $this->tmp . '/Reassign.php';
        file_put_contents($file, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            /** @param list<int> $xs */
            function reassign(array $xs, bool $cond): int
            {
                $a = 1; $a = 2;
                if ($cond) {
                    $v = 1;
                }
                $v = 2;
                $sum = 0;
                foreach ($xs as $x) {
                    $double = $x * 2;
                }
                $b = 1;
                $b = 2; // @phpstan-ignore functional.noReassignment

                return $a + $v + $sum + $b + ($double ?? 0);
            }
            PHP);
        $only = static fn (array $errors): array => array_values(array_filter(
            $errors,
            static fn (array $e): bool => $e[0] === $file && $e[2] === 'functional.noReassignment',
        ));

        [, $recommended] = $this->analyse($this->config("parameters:\n    paths:\n        - {$file}\n"));
        self::assertSame([], $only($recommended));

        [, $strict] = $this->analyse($this->strictConfig($file));
        self::assertSame([], $only($strict));

        [, $enabled] = $this->analyse($this->strictConfig($file, "        rules:\n            noReassignment: true\n"));
        self::assertSame([
            [$file, 10, 'functional.noReassignment'],
            [$file, 14, 'functional.noReassignment'],
        ], $only($enabled));
    }

    /**
     * Experimental functional.deepImmutability (P3): off in recommended and strict, enabled by
     * its switch, wired to the shared mutable/immutable types and to its own max depth.
     * With noMutablePropertyType on (strict), the direct DateTime on line 19 belongs to
     * that rule only; the generic trace on line 18 and the raw Box reached through Leaf
     * (line 20, unknown T) are deepImmutability's. Leaf::$inner itself (line 26) is
     * unknown too. With DateTime configured immutable, line 18 passes; maxDepth 2 turns the
     * Leaf path (Order -> Leaf -> Box) into a depth-cap unknown.
     */
    public function testDeepImmutabilityIsOffInPresetsAndCanBeEnabled(): void
    {
        $file = $this->tmp . '/Deep.php';
        file_put_contents($file, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            /** @template T */
            final readonly class Box
            {
                /** @param T $value */
                public function __construct(public mixed $value) {}
            }

            final readonly class Order
            {
                /** @param Box<\DateTime> $box */
                public function __construct(
                    public Box $box,
                    public \DateTime $at,
                    public Leaf $leaf,
                ) {}
            }

            final readonly class Leaf
            {
                public function __construct(public Box $inner) {}
            }
            PHP);
        $only = static fn (array $errors): array => array_values(array_filter(
            $errors,
            static fn (array $e): bool => $e[0] === $file && in_array($e[2], ['functional.deepImmutability', 'functional.noMutablePropertyType'], true),
        ));

        [, $recommended] = $this->analyse($this->config("parameters:\n    paths:\n        - {$file}\n"));
        self::assertSame([], $only($recommended));

        [, $strict] = $this->analyse($this->strictConfig($file, "        reportUnknownTypes: false\n"));
        self::assertSame([[$file, 19, 'functional.noMutablePropertyType']], $only($strict));

        [, $enabled] = $this->analyse($this->strictConfig($file, "        reportUnknownTypes: false\n        rules:\n            deepImmutability: true\n"));
        self::assertSame([
            [$file, 18, 'functional.deepImmutability'],
            [$file, 19, 'functional.noMutablePropertyType'],
            [$file, 20, 'functional.deepImmutability'],
            [$file, 26, 'functional.deepImmutability'],
        ], $only($enabled));

        [, $configured] = $this->analyse($this->strictConfig($file, "        reportUnknownTypes: false\n        immutableTypes:\n            - 'DateTime'\n        deepImmutabilityMaxDepth: 2\n        rules:\n            deepImmutability: true\n"));
        self::assertSame([
            [$file, 20, 'functional.deepImmutability'],
            [$file, 26, 'functional.deepImmutability'],
        ], $only($configured));
    }

    private const array EXPERIMENTAL_RULES = ['noReassignment', 'deepImmutability', 'hiddenMutation'];

    /**
     * presets/experimental.neon is presets/strict.neon with exactly the three experimental
     * switches turned on: every other resolved parameter is identical. The experimental
     * switches are off in recommended and strict.
     */
    public function testExperimentalPresetFlipsOnlyTheExperimentalSwitches(): void
    {
        $recommended = $this->dumpParameters('recommended');
        $strict = $this->dumpParameters('strict');
        $experimental = $this->dumpParameters('experimental');

        // The lists of included config files differ by construction.
        $ignored = ['additionalConfigFiles', 'allConfigFiles'];
        $diff = [];
        foreach (array_diff_key($experimental + $strict, array_flip($ignored)) as $key => $_) {
            $before = $strict[$key] ?? '(absent)';
            $after = $experimental[$key] ?? '(absent)';
            if ($before !== $after) {
                $diff[$key] = [$before, $after];
            }
        }
        ksort($diff);
        $expected = [];
        foreach (self::EXPERIMENTAL_RULES as $rule) {
            $expected['functional.rules.' . $rule] = [false, true];
        }
        ksort($expected);
        self::assertSame($expected, $diff);

        foreach (self::EXPERIMENTAL_RULES as $rule) {
            self::assertFalse($recommended['functional.rules.' . $rule]);
            self::assertFalse($strict['functional.rules.' . $rule]);
        }
    }

    /**
     * A Shop\Domain file with one finding per experimental rule: noReassignment (line 41),
     * hiddenMutation (line 39) and a generic property (line 21) that deepImmutability traces
     * only while noMutablePropertyType does not report it (reportUnknownTypes: false).
     */
    private function experimentalSample(): string
    {
        $file = $this->tmp . '/Experimental.php';
        file_put_contents($file, <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            use PhpstanFunctional\Attribute\Mutable;
            use PhpstanFunctional\Attribute\Mutates;

            /** @template T */
            final readonly class Crate
            {
                /** @param T $value */
                public function __construct(public mixed $value) {}
            }

            final readonly class Shipment
            {
                /** @param Crate<\DateTime> $crate */
                public function __construct(
                    public Crate $crate,
                    public \DateTime $at,
                ) {}
            }

            final class Tally
            {
                #[Mutable(reason: 'Running total')]
                private int $count = 0;

                #[Mutates(reason: 'Count one more')]
                public function add(): void
                {
                    $this->count++;
                }

                public function addTwice(): int
                {
                    $this->add();
                    $n = 1;
                    $n = 2;

                    return $n;
                }
            }
            PHP);

        return $file;
    }

    /**
     * Under the experimental preset the findings are exactly strict's plus the experimental
     * identifiers. strict's reportUnknownTypes makes noMutablePropertyType report the
     * generic Crate<DateTime> property (its T is Unknown to that rule), so deepImmutability
     * stays silent there (no double report); with reportUnknownTypes: false the same
     * property moves to deepImmutability.
     */
    public function testExperimentalPresetAddsOnlyExperimentalFindings(): void
    {
        $file = $this->experimentalSample();
        $experimentalIds = array_map(static fn (string $rule): string => 'functional.' . $rule, self::EXPERIMENTAL_RULES);
        $split = static function (array $errors) use ($experimentalIds): array {
            $experimental = [];
            $other = [];
            foreach ($errors as $error) {
                if (in_array($error[2], $experimentalIds, true)) {
                    $experimental[] = $error;
                } else {
                    $other[] = $error;
                }
            }

            return [$experimental, $other];
        };

        [, $strict] = $this->analyse($this->presetConfig('strict', $file));
        [, $experimental] = $this->analyse($this->presetConfig('experimental', $file));
        [$added, $rest] = $split($experimental);

        self::assertSame($strict, $rest, 'every non-experimental finding is unchanged');
        self::assertSame([
            [$file, 39, 'functional.hiddenMutation'],
            [$file, 41, 'functional.noReassignment'],
            // The legacy foreach-by-reference body overwrites its loop variable.
            ['src/Legacy/Cart.php', 45, 'functional.noReassignment'],
        ], $added);
        self::assertContains([$file, 21, 'functional.noMutablePropertyType'], $experimental);
        self::assertSame([], $this->errorsIn($experimental, 'src/Domain/'));

        [, $noUnknown] = $this->analyse($this->presetConfig('experimental', $file, "        reportUnknownTypes: false\n"));
        $properties = array_values(array_filter(
            $noUnknown,
            static fn (array $e): bool => $e[0] === $file && in_array($e[2], ['functional.deepImmutability', 'functional.noMutablePropertyType'], true),
        ));
        self::assertSame([
            [$file, 21, 'functional.deepImmutability'],
            [$file, 22, 'functional.noMutablePropertyType'],
        ], $properties);

        foreach ([$experimental, $noUnknown] as $errors) {
            $lines = array_map(
                static fn (array $e): string => $e[0] . ':' . $e[1],
                array_filter($errors, static fn (array $e): bool => in_array($e[2], ['functional.deepImmutability', 'functional.noMutablePropertyType'], true)),
            );
            self::assertSame(array_values(array_unique($lines)), array_values($lines), 'no property reported by both rules');
        }
    }

    #[DataProvider('experimentalRules')]
    public function testEachExperimentalRuleCanBeDisabled(string $rule): void
    {
        $file = $this->experimentalSample();
        $functional = "        reportUnknownTypes: false\n";

        [, $all] = $this->analyse($this->presetConfig('experimental', $file, $functional));
        [, $without] = $this->analyse($this->presetConfig('experimental', $file, $functional . "        rules:\n            {$rule}: false\n"));

        self::assertContains('functional.' . $rule, array_column($all, 2));
        self::assertSame(
            array_values(array_filter($all, static fn (array $e): bool => $e[2] !== 'functional.' . $rule)),
            $without,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function experimentalRules(): iterable
    {
        foreach (self::EXPERIMENTAL_RULES as $rule) {
            yield $rule => [$rule];
        }
    }

    /**
     * Baselines absorb the experimental findings too, including the collector-based ones
     * (hiddenMutation, noReassignment after a partial initialization), and new code is
     * still reported.
     */
    public function testBaselineWithExperimentalPreset(): void
    {
        $file = $this->experimentalSample();
        $config = $this->presetConfig('experimental', $file, "        reportUnknownTypes: false\n");
        $baseline = $this->tmp . '/phpstan-baseline.neon';

        [$generateExit] = $this->analyse($config, ['--generate-baseline=' . $baseline]);
        self::assertSame(0, $generateExit);
        $contents = (string) file_get_contents($baseline);
        foreach (self::EXPERIMENTAL_RULES as $rule) {
            self::assertStringContainsString('functional.' . $rule, $contents);
        }

        $withBaseline = $this->tmp . '/with-baseline.neon';
        file_put_contents($withBaseline, "includes:\n    - {$config}\n    - {$baseline}\n");
        [$exitCode, $errors] = $this->analyse($withBaseline);
        self::assertSame(0, $exitCode);
        self::assertSame([], $errors);

        mkdir($this->tmp . '/new');
        file_put_contents($this->tmp . '/new/Fresh.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Shop\Domain;

            function fresh(bool $cond): int
            {
                if ($cond) {
                    $v = 1;
                }
                $v = 2;

                return $v;
            }
            PHP);
        $withNewCode = $this->tmp . '/with-new-code.neon';
        file_put_contents($withNewCode, "includes:\n    - {$withBaseline}\nparameters:\n    paths:\n        - {$this->tmp}/new\n");
        [$exitCode, $errors] = $this->analyse($withNewCode);
        self::assertSame(1, $exitCode);
        self::assertSame([[$this->tmp . '/new/Fresh.php', 12, 'functional.noReassignment']], $errors);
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
     * Resolved parameters (`phpstan dump-parameters --json`) of a config that only includes
     * presets/<preset>.neon, flattened to dotted keys. Lists are kept whole.
     *
     * @return array<string, mixed>
     */
    private function dumpParameters(string $preset): array
    {
        $config = $this->tmp . '/dump-' . $preset . '.neon';
        file_put_contents($config, sprintf(
            "includes:\n    - %s\nparameters:\n    level: 8\n    paths:\n        - %s\n",
            realpath(self::PACKAGE_ROOT . '/presets/' . $preset . '.neon'),
            realpath(self::PROJECT . '/src'),
        ));
        $command = [
            PHP_BINARY,
            self::PACKAGE_ROOT . '/vendor/bin/phpstan',
            'dump-parameters',
            '--json',
            '--configuration=' . $config,
        ];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, realpath(self::PACKAGE_ROOT) ?: null);
        self::assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $stderr);
        $parameters = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($parameters);

        $flat = [];
        $walk = static function (array $values, string $prefix) use (&$walk, &$flat): void {
            foreach ($values as $key => $value) {
                if (is_array($value) && $value !== [] && !array_is_list($value)) {
                    $walk($value, $prefix . $key . '.');
                } else {
                    $flat[$prefix . $key] = $value;
                }
            }
        };
        $walk($parameters, '');

        return $flat;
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
