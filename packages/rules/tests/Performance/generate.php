<?php

declare(strict_types=1);

/**
 * Generates the fixed ~10k-line performance fixture for design §10.
 *
 *   php generate.php <output-dir>
 *
 * Deterministic (no randomness): mostly clean domain code (readonly value objects,
 * #[Mutable]/#[Mutates] aggregates, collections, closures, loops) plus a legacy slice
 * that triggers every rule, so both the "nothing to report" and the error paths run.
 */

$out = $argv[1] ?? throw new InvalidArgumentException('usage: generate.php <output-dir>');
if (is_dir($out)) {
    /** @var iterable<SplFileInfo> $entries */
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($out, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}

$modules = 10;
$perModule = 5;
$lines = 0;

for ($m = 0; $m < $modules; $m++) {
    $ns = sprintf('Perf\\Domain\\Module%02d', $m);
    $dir = sprintf('%s/Domain/Module%02d', $out, $m);
    mkdir($dir, 0777, true);

    for ($c = 0; $c < $perModule; $c++) {
        $files = [
            "Value{$c}" => valueObject($ns, "Value{$c}"),
            "Aggregate{$c}" => aggregate($ns, "Aggregate{$c}", "Value{$c}"),
        ];
        foreach ($files as $class => $code) {
            file_put_contents("{$dir}/{$class}.php", $code);
            $lines += substr_count($code, "\n");
        }
    }
}

mkdir("{$out}/Legacy", 0777, true);
for ($l = 0; $l < 10; $l++) {
    $code = legacy("Legacy{$l}");
    file_put_contents("{$out}/Legacy/Legacy{$l}.php", $code);
    $lines += substr_count($code, "\n");
}

fwrite(STDOUT, "Generated {$lines} lines in {$out}\n");

function valueObject(string $ns, string $class): string
{
    return <<<PHP
        <?php

        declare(strict_types=1);

        namespace {$ns};

        final readonly class {$class}
        {
            public function __construct(
                public int \$amount,
                public string \$currency,
                public ?string \$label = null,
            ) {
                if (\$amount < 0) {
                    throw new \InvalidArgumentException('Amount must not be negative');
                }
            }

            public function add(self \$other): self
            {
                \$this->assertSameCurrency(\$other);

                return new self(\$this->amount + \$other->amount, \$this->currency, \$this->label);
            }

            public function subtract(self \$other): self
            {
                \$this->assertSameCurrency(\$other);

                return new self(max(0, \$this->amount - \$other->amount), \$this->currency, \$this->label);
            }

            public function withLabel(string \$label): self
            {
                return new self(\$this->amount, \$this->currency, \$label);
            }

            public function multiply(int \$factor): self
            {
                return new self(\$this->amount * \$factor, \$this->currency, \$this->label);
            }

            public function isZero(): bool
            {
                return \$this->amount === 0;
            }

            public function equals(self \$other): bool
            {
                return \$this->amount === \$other->amount && \$this->currency === \$other->currency;
            }

            /**
             * @param list<self> \$values
             */
            public static function sum(array \$values, string \$currency): self
            {
                return array_reduce(
                    \$values,
                    static fn (self \$carry, self \$item): self => \$carry->add(\$item),
                    new self(0, \$currency),
                );
            }

            private function assertSameCurrency(self \$other): void
            {
                if (\$other->currency !== \$this->currency) {
                    throw new \InvalidArgumentException('Currency mismatch');
                }
            }
        }

        PHP;
}

function aggregate(string $ns, string $class, string $value): string
{
    return <<<PHP
        <?php

        declare(strict_types=1);

        namespace {$ns};

        use PhpstanFunctional\Attribute\Mutable;
        use PhpstanFunctional\Attribute\Mutates;

        final class {$class}
        {
            public const string OPEN = 'open';
            public const string CLOSED = 'closed';

            #[Mutable(reason: 'Lifecycle state of the aggregate')]
            private string \$status = self::OPEN;

            /** @var list<{$value}> */
            #[Mutable(reason: 'Collected line items')]
            private array \$lines = [];

            /** @var array<string, int> */
            #[Mutable(reason: 'Per-currency counters')]
            private array \$counters = [];

            #[Mutable(reason: 'Revision for optimistic locking')]
            private int \$revision = 0;

            public function __construct(
                public readonly string \$id,
                private readonly string \$currency,
            ) {
                \$this->counters[\$currency] = 0;
            }

            #[Mutates(reason: 'Add one line item')]
            public function addLine({$value} \$line): void
            {
                if (\$this->status !== self::OPEN) {
                    throw new \LogicException('Closed');
                }
                \$this->lines[] = \$line;
                \$this->counters[\$line->currency] = (\$this->counters[\$line->currency] ?? 0) + 1;
                ++\$this->revision;
            }

            #[Mutates(reason: 'Remove line items matching a label')]
            public function removeLabelled(string \$label): void
            {
                \$kept = [];
                foreach (\$this->lines as \$line) {
                    if (\$line->label !== \$label) {
                        \$kept[] = \$line;
                    }
                }
                \$this->lines = \$kept;
                \$this->revision++;
            }

            #[Mutates(reason: 'Close the aggregate')]
            public function close(): void
            {
                \$this->status = self::CLOSED;
                \$this->revision += 1;
                unset(\$this->counters['tmp']);
            }

            public function total(): {$value}
            {
                return {$value}::sum(\$this->lines, \$this->currency);
            }

            /**
             * @return list<string>
             */
            public function labels(): array
            {
                return array_values(array_filter(
                    array_map(static fn ({$value} \$line): ?string => \$line->label, \$this->lines),
                    static fn (?string \$label): bool => \$label !== null,
                ));
            }

            public function count(): int
            {
                return count(\$this->lines);
            }

            public function revision(): int
            {
                return \$this->revision;
            }

            public function status(): string
            {
                return \$this->status;
            }

            /**
             * @return array<string, int>
             */
            public function counters(): array
            {
                return \$this->counters;
            }

            public function describe(): string
            {
                \$parts = [];
                foreach (\$this->lines as \$index => \$line) {
                    \$parts[] = sprintf('%d:%d %s', \$index, \$line->amount, \$line->currency);
                }

                return implode(', ', \$parts);
            }
        }

        PHP;
}

function legacy(string $class): string
{
    return <<<PHP
        <?php

        declare(strict_types=1);

        namespace Perf\Legacy;

        class {$class}
        {
            /** @var array<string, string> */
            private static array \$cache = [];

            /** @var list<string> */
            public array \$items = [];

            public string \$name = '';

            /**
             * @param list<string> \$items
             */
            public function setItems(array \$items): void
            {
                \$this->items = \$items;
            }

            public function setName(string \$name): void
            {
                \$this->name = \$name;
            }

            public function add(string \$item): void
            {
                \$this->items[] = \$item;
            }

            /**
             * @param list<int> \$values
             */
            public static function double(array &\$values): void
            {
                foreach (\$values as &\$value) {
                    \$value *= 2;
                }
                self::\$cache['doubled'] = 'yes';
            }

            public static function cached(string \$key): ?string
            {
                return self::\$cache[\$key] ?? null;
            }
        }

        PHP;
}
