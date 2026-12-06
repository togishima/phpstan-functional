# phpstan-functional

PHPStan rules for pragmatic functional programming in PHP: **immutable by default,
explicit mutation**. This is a set of static checks for CI, not a language extension. See
[docs/design.md](docs/design.md).

**Status: v0.2 (unreleased).** All six MVP rules and the two opt-in P2 rules
(`noMutablePropertyType`, `immutableParameter`) are implemented. Compatibility and the
spike results are in [ADR 0001](docs/adr/0001-p0-feasibility.md). P1 decisions and
performance numbers are in [docs/p1-note.md](docs/p1-note.md), P2 decisions in
[docs/p2-note.md](docs/p2-note.md). A passing analysis is not a
proof of immutability; each rule page lists what it does **not** analyse.

## Install

The attributes stay in production code, so they go in `require`. The rules are dev-only.

```bash
composer require phpstan-functional/attributes
composer require --dev phpstan-functional/rules
```

The rules are never enabled automatically: there is no `extra.phpstan` entry, so
`phpstan/extension-installer` does not activate them. Include a preset explicitly.

Requires PHP ^8.3 and PHPStan ^2.1.18 (verified on 2.1.18 and 2.4.0).

## Configure

```neon
includes:
    - vendor/phpstan-functional/rules/presets/recommended.neon

parameters:
    level: 8
    paths:
        - src
    functional:
        includeNamespaces:
            - 'App\Domain'      # single backslashes: NEON single quotes do not escape
        excludeNamespaces: []   # exclusion wins over inclusion
        excludePaths: []        # relative to this config file; fnmatch patterns allowed (`*` crosses `/`, like PHPStan's excludePaths)
        # Optional overrides of the preset:
        # mutableMustBePrivate: false
        # rules:
        #     noSetter: false
```

- **Scope:** decided by the *lexical* namespace and file of the diagnosed code.
- **Namespace matching:** on `\` boundaries and case-insensitive, so `App\Domain` does not
  match `App\DomainExtra`.
- **Empty `includeNamespaces`:** `[]` means everything. Empty, whitespace-only, or
  backslash-only *entries* (such as `''`, `'\'`, or `'\\'`) are rejected as
  configuration errors rather than silently ignored.
- **Doubled backslashes** (`'App\\Domain\\'`) are accepted too.
- **`excludePaths` globs:** `fnmatch()` runs without `FNM_PATHNAME` (matching PHPStan's
  `excludePaths`), so `*` crosses `/` — e.g. `src/Legacy/*` excludes both
  `src/Legacy/A.php` and `src/Legacy/Sub/B.php`.

### Rule switches

| Parameter | `config/services.neon` | `presets/recommended.neon` |
|---|---|---|
| `functional.rules.requireReadonly` | `false` | `true` |
| `functional.rules.invalidMutable` | `false` | `true` |
| `functional.rules.explicitMutation` | `false` | `true` |
| `functional.rules.noSetter` | `false` | `true` |
| `functional.rules.noReference` | `false` | `true` |
| `functional.rules.mutableStaticState` | `false` | `true` |
| `functional.mutableMustBePrivate` | `false` | `true` |

`presets/strict.neon` includes the recommended preset and additionally enables
`noMutablePropertyType` and `immutableParameter` and `reportUnknownTypes`. Include **one**
preset (strict already includes recommended; including both is a PHPStan error):

```neon
includes:
    - vendor/phpstan-functional/rules/presets/strict.neon
```

| Parameter | `config/services.neon` | `recommended.neon` | `strict.neon` |
|---|---|---|---|
| `functional.rules.noMutablePropertyType` | `false` | `false` | `true` |
| `functional.rules.immutableParameter` | `false` | `false` | `true` |
| `functional.reportUnknownTypes` | `false` | `false` | `true` |
| `functional.mutableTypes` / `functional.immutableTypes` | `[]` | `[]` | `[]` |

Including only `config/services.neon` registers the services but enables no rule. All keys
are validated by `parametersSchema`, so a typo in a key is a configuration error.

## Rules

| Identifier | What it enforces |
|---|---|
| [`functional.requireReadonly`](docs/rules/functional.requireReadonly.md) | Instance properties are readonly or `#[Mutable]`; with the preset, `#[Mutable]` properties are private |
| [`functional.invalidMutable`](docs/rules/functional.invalidMutable.md) | `#[Mutable]`/`#[Mutates]` misuse: missing/blank/unresolvable reason, readonly contradiction, wrong target, duplicates |
| [`functional.explicitMutation`](docs/rules/functional.explicitMutation.md) | Writes to `$this->prop` need `#[Mutates]` on the method **and** `#[Mutable]` on the property (constructor excepted; closures never) |
| [`functional.noSetter`](docs/rules/functional.noSetter.md) | No public/protected `setX()` methods, no `__set` |
| [`functional.noReference`](docs/rules/functional.noReference.md) | No `&` parameters, return-by-ref, `=&`, foreach by-ref, `use (&$x)`, `[&$x]` |
| [`functional.mutableStaticState`](docs/rules/functional.mutableStaticState.md) | No static properties |
| [`functional.noMutablePropertyType`](docs/rules/functional.noMutablePropertyType.md) | *(opt-in, strict preset)* Properties must not hold known mutable types (`DateTime`, `ArrayObject`, ...), also inside unions and arrays |
| [`functional.immutableParameter`](docs/rules/functional.immutableParameter.md) | *(opt-in, strict preset)* Parameters are read-only unless `#[Mutable]`: no writes, `#[Mutates]` calls or by-reference passing |

Identifiers are stable. Use them in `ignoreErrors` and in baselines.

### Intentional mutation

```php
use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Counter
{
    #[Mutable(reason: 'Counter is an intentionally stateful accumulator')]
    private int $count = 0;

    #[Mutates(reason: 'Record one event')]
    public function increment(): void
    {
        ++$this->count;
    }
}
```

`#[Mutable]` can also mark a **parameter** the function intentionally modifies
(`functional.immutableParameter`, since v0.2):

```php
function cancel(#[Mutable(reason: 'Command updates its argument')] Order $order): void
{
    $order->cancel();
}
```

For properties, both declarations are required, and neither replaces the other. A reason must resolve to a
non-blank string, normally a literal. There is no class-wide permission in the MVP.

## Adoption (design §9)

1. **Start narrow.** Enable the recommended preset for one namespace or directory with
   `includeNamespaces` / `excludePaths`.
2. **Baseline existing violations.** Run
   `vendor/bin/phpstan analyse --generate-baseline=phpstan-functional-baseline.neon` and
   include that file. New violations are still reported; this is integration-tested.
   - Do not overwrite an existing baseline. Generate a separate file, or regenerate your
     existing baseline deliberately.
3. **Fix what you can.** Remove violations, and the baseline entries with them. Mark
   legitimate state changes with `#[Mutable]` / `#[Mutates]` and a reason.
4. **Widen the scope.** Add namespaces, or switch individual rules off where they do not fit
   yet.

## Coexistence with other packages

This package has no dependency on other rule packages. Where packages overlap, disable one
side for the namespaces checked here:

| Other rule | Overlaps with | Guidance |
|---|---|---|
| shipmonk `enforceReadonlyPublicProperty` (`shipmonk.publicPropertyNotReadonly`) | `functional.requireReadonly` (public typed properties) | Disable globally via `shipmonkRules.enforceReadonlyPublicProperty.enabled: false`, or ignore `shipmonk.publicPropertyNotReadonly` per `path` in `ignoreErrors` |
| shipmonk `shipmonk.unsettingClassProperty` | `functional.explicitMutation` (`unset($this->prop)`) | Narrow overlap; ignore one identifier |
| strict-rules `property.dynamicName` | `functional.explicitMutation` (`$this->{$name}`) | Narrow overlap; ignore one identifier |
| Phauthentic `ClassMustBeReadonlyRule` / `ForbiddenAccessorsRule` | `requireReadonly` / `noSetter` | Avoid overlapping regexes on the same namespaces |
| PHPStan core `arguments.count`, `attribute.nonRepeatable`, `attribute.target` | `functional.invalidMutable` (missing reason, duplicates, wrong target) | Both report; see [invalidMutable](docs/rules/functional.invalidMutable.md#overlap-with-phpstan-core-documented-intentional) |

Live side-by-side runs of `shipmonk/phpstan-rules`, `phpstan/phpstan-strict-rules`, and
`phauthentic/phpstan-rules` alongside `phpstan-functional/rules` are recorded in
[docs/research/oss-live-check.md](docs/research/oss-live-check.md).

## Layout

- `packages/attributes`: `phpstan-functional/attributes`, holding `#[Mutable]` (properties and, since v0.2, parameters) and
  `#[Mutates]`. PHPStan-independent.
- `packages/rules`: `phpstan-functional/rules`, holding the rules, `config/services.neon`
  and `presets/`.
- `docs/`: the design, ADRs, the rule pages and the P1/P2 notes.

## Development

```bash
cd packages/rules
php8.4 ~/.local/bin/composer install
php8.4 vendor/bin/phpunit                        # rules, integration (real phpstan binary), baseline
php8.4 vendor/bin/phpstan analyse                # self-analysis at level max + bleedingEdge
php8.4 tests/Performance/bench.php 5 parallel    # performance smoke (design §10)
```
