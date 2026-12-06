# Live Check: `dave-liddament/phpstan-effect-system` (Design §14)

- **Date:** 2026-12-06
- **Environment:** PHP 8.4.28 (primary), PHP 8.3.37, PHP 8.6.0, Composer 2.11.3, PHPStan 2.4.0
- **Purpose:** Empirically test Composer installation, version constraints, and runtime behavior of `dave-liddament/phpstan-effect-system` on a minimal mutation fixture (in `~/.cache/pf-scratch/effect-check`, deleted after capture), rather than relying on README descriptions alone ([design.md](../design.md) §6.4, §8, §14).

## 1. Scratch Project Setup & Composer Resolution

Scratch `composer.json` combining `phpstan-functional/attributes`, `phpstan-functional/rules`, `phpstan/phpstan: 2.4.0`, and `dave-liddament/phpstan-effect-system: *`:

```json
{
    "name": "phpstan-functional/scratch-effect-check",
    "type": "project",
    "repositories": [
        {
            "type": "path",
            "url": "/home/hatch/workspace/phpstan-functional/packages/attributes",
            "options": {"symlink": true}
        },
        {
            "type": "path",
            "url": "/home/hatch/workspace/phpstan-functional/packages/rules",
            "options": {"symlink": true}
        }
    ],
    "require": {
        "php": "^8.3",
        "phpstan-functional/attributes": "@dev"
    },
    "require-dev": {
        "phpstan/phpstan": "2.4.0",
        "phpstan-functional/rules": "@dev",
        "dave-liddament/phpstan-effect-system": "*"
    },
    "minimum-stability": "dev",
    "prefer-stable": true
}
```

### 1.1 Install on PHP 8.4.28 + PHPStan 2.4.0

Command:

```bash
php8.4 ~/.local/bin/composer install --no-interaction
php8.4 ~/.local/bin/composer show --no-interaction dave-liddament/phpstan-effect-system
```

Resolved versions:
- `dave-liddament/phpstan-effect-system`: **`0.2.0`** (MIT, `type: phpstan-extension`, released `2026-10-09`, commit `7bc612092e50451aff8d71c208645165aaa8fdc0`)
- `phpstan/phpstan`: `2.4.0`
- `phpstan-functional/attributes`: `dev-main`
- `phpstan-functional/rules`: `dev-main`

Observed `composer.json` constraints in `vendor/dave-liddament/phpstan-effect-system/composer.json`:

```json
"type": "phpstan-extension",
"require": {
    "php": "~8.4.0 || ~8.5.0",
    "phpstan/phpstan": "^2.2"
},
"extra": {
    "phpstan": {
        "includes": [
            "extension.neon"
        ]
    }
}
```

### 1.2 PHP 8.3 and PHP 8.6 Constraint Checks

Commands & exit codes:

```bash
php8.3 ~/.local/bin/composer update --dry-run --no-interaction   # exit 2
php8.6 ~/.local/bin/composer update --dry-run --no-interaction   # exit 2
```

Verbatim Composer failure output on PHP 8.3.37:

```text
Your requirements could not be resolved to an installable set of packages.

  Problem 1
    - Root composer.json requires dave-liddament/phpstan-effect-system * -> satisfiable by dave-liddament/phpstan-effect-system[dev-orb-setup, dev-effect-inference, dev-main, dev-composer-project-e2e, dev-pattern-rule-exemptions, dev-phpstan-attributes, 0.2.0].
    - dave-liddament/phpstan-effect-system[dev-orb-setup, dev-effect-inference, dev-main, dev-composer-project-e2e, dev-pattern-rule-exemptions, dev-phpstan-attributes, 0.2.0] require php ~8.4.0 || ~8.5.0 -> your php version (8.3.37) does not satisfy that requirement.
```

Verbatim Composer failure output on PHP 8.6.0:

```text
Your requirements could not be resolved to an installable set of packages.

  Problem 1
    - Root composer.json requires dave-liddament/phpstan-effect-system * -> satisfiable by dave-liddament/phpstan-effect-system[dev-orb-setup, dev-effect-inference, dev-main, dev-composer-project-e2e, dev-pattern-rule-exemptions, dev-phpstan-attributes, 0.2.0].
    - dave-liddament/phpstan-effect-system[dev-orb-setup, dev-effect-inference, dev-main, dev-composer-project-e2e, dev-pattern-rule-exemptions, dev-phpstan-attributes, 0.2.0] require php ~8.4.0 || ~8.5.0 -> your php version (8.6.0) does not satisfy that requirement.
```

## 2. Minimal Mutation Fixtures & Behavior

Two fixtures were tested on PHP 8.4.28 / PHPStan 2.4.0 (`level: 8`, `effects.allowedEffects: ['mutates']`):

1. `src/PlainMutation.php` (direct `$this->count++` in `inc()`, 2-hop `entry() -> helper() -> inc()`, with `#[EffectFree('mutates')]` on `entry()` and **no** `#[Effect]` attribute):

```php
final class PlainMutation
{
    private int $count = 0;

    public function inc(): void
    {
        $this->count++;
    }

    public function helper(): void
    {
        $this->inc();
    }

    #[EffectFree('mutates')]
    public function entry(): void
    {
        $this->helper();
    }
}
```

2. `src/AnnotatedMutation.php` (identical except `#[Effect('mutates')]` added on `inc()`).

### 2.1 `phpstan-effect-system` Standalone Results

| Run | Paths passed | Exit | Result |
|---|---|---:|---|
| `phpstan-plain.neon` (`PlainMutation.php`) | file `src/PlainMutation.php` | 0 | 0 errors |
| `phpstan-plain-dir.neon` (`src-plain/`) | dir `src-plain` | 0 | **0 errors** (does not infer effects from `$this->count++` AST writes) |
| `phpstan-annotated.neon` (`AnnotatedMutation.php`) | file `src/AnnotatedMutation.php` | 0 | **0 errors** (`EffectSystemRule` returns `[]` when `CollectedDataNode::isOnlyFilesAnalysis()` is true) |
| `phpstan-annotated-dir.neon` (`src/`) | dir `src` | 1 | **1 error** (`effects.violation` on `AnnotatedMutation::entry()` line 25) |

Verbatim JSON output for `phpstan-annotated-dir.neon`:

```json
{"totals":{"errors":0,"file_errors":1},"files":{"/home/hatch/.cache/pf-scratch/effect-check/src/AnnotatedMutation.php":{"errors":1,"messages":[{"message":"Method EffectCheck\\AnnotatedMutation::entry() is #[EffectFree('mutates')] but reaches effect 'mutates': EffectCheck\\AnnotatedMutation::entry() -> EffectCheck\\AnnotatedMutation::helper() -> EffectCheck\\AnnotatedMutation::inc() (declares #[Effect('mutates')]).","line":25,"ignorable":true,"identifier":"effects.violation"}]}},"errors":[]}
```

### 2.2 Combined Run (`presets/strict.neon` + `extension.neon`)

Command (`paths: [src]`):

```bash
php8.4 vendor/bin/phpstan analyse --no-progress --error-format=json -c phpstan-combined-dir.neon
```

Verbatim JSON output (exit 1, 5 errors total, zero duplicate identifiers):

```json
{"totals":{"errors":0,"file_errors":5},"files":{"/home/hatch/.cache/pf-scratch/effect-check/src/AnnotatedMutation.php":{"errors":3,"messages":[{"message":"Property EffectCheck\\AnnotatedMutation::$count must be readonly or explicitly marked #[Mutable].","line":12,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Mutation of $this->count requires #[Mutates] on EffectCheck\\AnnotatedMutation::inc().","line":17,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"},{"message":"Method EffectCheck\\AnnotatedMutation::entry() is #[EffectFree('mutates')] but reaches effect 'mutates': EffectCheck\\AnnotatedMutation::entry() -> EffectCheck\\AnnotatedMutation::helper() -> EffectCheck\\AnnotatedMutation::inc() (declares #[Effect('mutates')]).","line":25,"ignorable":true,"identifier":"effects.violation"}]},"/home/hatch/.cache/pf-scratch/effect-check/src/PlainMutation.php":{"errors":2,"messages":[{"message":"Property EffectCheck\\PlainMutation::$count must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Mutation of $this->count requires #[Mutates] on EffectCheck\\PlainMutation::inc().","line":15,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

## 3. Architectural & Constraint Assessment

`phpstan-functional/rules` **cannot** depend on `dave-liddament/phpstan-effect-system`:

1. **Incompatible PHP & PHPStan constraints:** `0.2.0` requires `php: ~8.4.0 || ~8.5.0` (blocking PHP 8.3 and PHP 8.6) and `phpstan/phpstan: ^2.2` (blocking our `^2.1.18` floor).
2. **Auto-include conflict:** `0.2.0` declares `type: phpstan-extension` with `extra.phpstan.includes: ["extension.neon"]`, violating `phpstan-functional` §7 (explicit preset opt-in only).
3. **Different contract model (`pure`/effects vs `mutation-free`):** `phpstan-effect-system` does not infer state mutation from property-write AST nodes; it tracks explicit `#[Effect('...')]` / `stubs` annotations into opt-in `#[EffectFree('...')]` sinks (ideal for general I/O, HTTP, DB, or `slow` boundaries). By contrast, `phpstan-functional` assumes methods are **mutation-free by default** unless marked `#[Mutates]`.
4. **Coexistence works cleanly on PHP 8.4/8.5 + PHPStan >= 2.2:** Users who want both `mutation-free` enforcement (`phpstan-functional`) and general I/O / `#[EffectFree]` boundary tracking (`phpstan-effect-system`) can install both side by side with zero duplicate diagnostics.
