# phpstan-functional

PHPStan rules for pragmatic functional programming in PHP: **immutable by default,
explicit mutation**. This is a set of static checks for CI, not a language extension. See
[docs/design.md](docs/design.md).

**Status: v0.3 (unreleased).** All six MVP rules, the two opt-in P2 rules
(`noMutablePropertyType`, `immutableParameter`) and three **experimental** P3 rules
(`noReassignment`, `deepImmutability`, `hiddenMutation`; see
[Experimental rules](#experimental-rules)) are implemented. See the
[documentation index](#documentation) for the design, ADRs and per-phase notes. A passing
analysis is not a proof of immutability; each rule page lists what it does **not**
analyse.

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

`presets/experimental.neon` includes the strict preset and additionally turns on the three
experimental rules. Nothing else changes (integration-tested by comparing the resolved
parameters of both presets). Read [Experimental rules](#experimental-rules) before using
it.

| Parameter | `services.neon` | `recommended.neon` | `strict.neon` | `experimental.neon` |
|---|---|---|---|---|
| `functional.rules.noReassignment` | `false` | `false` | `false` | `true` |
| `functional.rules.deepImmutability` | `false` | `false` | `false` | `true` |
| `functional.rules.hiddenMutation` | `false` | `false` | `false` | `true` |
| `functional.deepImmutabilityMaxDepth` | `16` | `16` | `16` | `16` |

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
| [`functional.noReassignment`](docs/rules/functional.noReassignment.md) | *(experimental)* Local variables and parameters are bound once |
| [`functional.deepImmutability`](docs/rules/functional.deepImmutability.md) | *(experimental)* `readonly` / final-readonly classes are immutable through their whole object graph, including generic arguments |
| [`functional.hiddenMutation`](docs/rules/functional.hiddenMutation.md) | *(experimental)* Calls on `$this` state that mutate (directly or transitively) and child-object writes need `#[Mutates]` on the caller |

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

## Experimental rules

These three rules ship as **experimental** (design §11 P3; each got a "Narrowed-Go" verdict
in [ADR 0002](docs/adr/0002-p3-experimental-feasibility.md)). They are off in
`config/services.neon`, `recommended.neon` and `strict.neon`, and on in
`presets/experimental.neon`. Their messages, scope and switches may change in any release,
and they have **not** been calibrated on real-world code. Every limit below is a place
where the rule stays silent (fail-open) or behaves differently than you might assume.

**[`functional.noReassignment`](docs/rules/functional.noReassignment.md)**: no rebinding
of locals and parameters.

- Exemption is only PHPStan's native `// @phpstan-ignore functional.noReassignment` (PHP has
  no attributes on local variables). Imperative `for` counters (`$i++`) are always reported.
- **Fail-open:** a partial initialization *inside a loop body* (`foreach (...) { if ($c) {
  $v = 1; } $v = 2; }`) is not reported, and neither is a value carried across iterations
  by a variable first assigned inside the loop (`$prev = $x` at the end of the body). The
  public Scope API cannot tell these apart from fresh per-iteration variables.
- **Fail-open:** code after `extract()` or variable-variables, `$$name = ...`, reference
  assignment and writes through references, by-reference arguments (`sort($xs)`),
  `catch (E $e)` rebinding, `static`/`global` declarations, superglobals, and file-level
  code outside functions.

**[`functional.deepImmutability`](docs/rules/functional.deepImmutability.md)**: classes
that claim immutability (native `readonly class`, or `final` with only readonly
properties) must be immutable through the whole object graph.

- **Unknown is always reported.** Interfaces, abstract and non-final classes, `Closure`,
  `mixed`, `object`, `callable`, intersections, generic classes used without type
  arguments, and graphs deeper than `deepImmutabilityMaxDepth` cannot be shown immutable
  and are findings. There is no fail-open switch for this rule. Expect a high Unknown rate
  on code that stores interfaces or framework/vendor objects. The rate on real code has not
  been measured.
- **Inside the experimental preset it is mostly silent.** It never reports a property that
  `noMutablePropertyType` reports, and the strict preset's `reportUnknownTypes: true` makes
  that rule report every Unknown, including generic properties such as `Box<DateTime>`.
  On this rule's test fixtures the experimental preset adds no `deepImmutability` finding.
  Add `reportUnknownTypes: false` to get its generic traces and deep paths (the shallow
  rule then reports known mutable types only).
- Method bodies are not analysed. Inherited generic specializations (`@extends
  Box<DateTime>`) are re-checked only when another checked class reaches the child.

**[`functional.hiddenMutation`](docs/rules/functional.hiddenMutation.md)**: state changes
hidden behind calls (`$this->child->increment()`, transitively) and child-object writes.

- **Needs whole-program analysis.** It decides a call by what the called method does across
  files. Run it on directories (CI).
- **Single-file degradation:** when PHPStan is given only files (`phpstan analyse
  src/Order.php`, editor or pre-commit integrations passing changed files), every
  cross-file finding is **silently dropped**. Only same-file calls, child-object writes and
  closures are reported. A clean files-only run says nothing about cross-file mutation.
- **Fail-open:** dynamic calls (`$this->{$m}()`, `$fn()`), receivers typed
  `mixed`/`object`, calls on call results and aliases of `$this`, interface or abstract
  calls whose declaration lacks `#[Mutates]` (implementations are never guessed),
  `__call`/`__set` magic and property hooks. Methods outside the analysed paths
  (`vendor/`) count only through their own `#[Mutates]`.
- It checks *mutation-free*, not *pure*: I/O, time and randomness are not reported.

Performance with the experimental preset is recorded in
[docs/p3-note.md](docs/p3-note.md#performance-design-10).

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
- `docs/`: see [Documentation](#documentation).

## Documentation

| Document | Contents |
|---|---|
| [docs/design.md](docs/design.md) | Design (Japanese): goals, non-goals, rule catalogue, phases |
| [docs/adr/0001-p0-feasibility.md](docs/adr/0001-p0-feasibility.md) | P0 spike: PHPStan API feasibility, compatibility |
| [docs/adr/0002-p3-experimental-feasibility.md](docs/adr/0002-p3-experimental-feasibility.md) | P3 probes and the verdict for each experimental rule |
| [docs/p1-note.md](docs/p1-note.md) | v0.1 MVP: decisions, performance of the recommended preset |
| [docs/p2-note.md](docs/p2-note.md) | v0.2: `noMutablePropertyType`, `immutableParameter`, strict preset |
| [docs/p3-note.md](docs/p3-note.md) | v0.3: experimental rules and preset, performance of all presets, verification matrix |
| [docs/rules/](docs/rules/) | One page per rule identifier |
| [docs/research/](docs/research/) | Existing OSS survey, live coexistence checks, `phpstan-effect-system` check, P0 review |

## Development

```bash
cd packages/rules
php8.4 ~/.local/bin/composer install
php8.4 vendor/bin/phpunit                        # rules, integration (real phpstan binary), baseline
php8.4 vendor/bin/phpstan analyse                # self-analysis at level max + bleedingEdge
php8.4 tests/Performance/bench.php 5 parallel    # performance smoke (design §10)
php8.4 tests/Performance/bench.php 5 parallel experimental   # same with another preset
```
