# ADR 0001: P0 feasibility spike — custom rules, packaging, PHPStan API surface

- Status: Accepted (P0 spike)
- Date: 2026-12-06
- Related: [design.md](../design.md) §3, §5.1, §5.2, §7, §10, §11 (P0), §14; [research/existing-oss.md](../research/existing-oss.md)

## Context

P0 has to show that the design can be built with PHPStan 2.x public APIs before any
MVP work starts. The spike implements exactly one real rule (`functional.requireReadonly`),
the scope filter, the NEON registration and preset, and a probe of the nodes §5.2 needs.
Everything in this ADR marked **verified** was run on this machine on 2026-12-06. Anything
not run is listed under "Open risks / unverified".

## (a) Existing OSS: implement custom, take zero rule-package dependencies

Source: `docs/research/existing-oss.md` (checked against Packagist/GitHub on 2026-12-06).
That report evaluated Phauthentic/phpstan-rules 1.10.0, shipmonk/phpstan-rules 4.4.1,
phpstan/phpstan-strict-rules 2.1.3, DaveLiddament/phpstan-architecture-rules (unreleased),
and DaveLiddament/phpstan-effect-system 0.2.0. I did not install them for this spike.

**Decision:** every MVP rule is implemented in this project. `phpstan-functional/rules`
depends on **no** other rule package; its only runtime requirements are
`phpstan/phpstan` and `phpstan-functional/attributes`.

Why:

- None of them enforces readonly-by-default for private/protected properties with a
  `#[Mutable(reason:)]` opt-in, validates `#[Mutable]`/`#[Mutates]`, or checks direct `$this`
  writes, references or static properties.
- Most of them declare `extra.phpstan.includes`. With `phpstan/extension-installer`, a Composer
  dependency on one would silently turn on unrelated rules. strict-rules would also override
  core parameters. That conflicts with design §7 (explicit opt-in only).
- There are constraint and stability mismatches: architecture-rules is not on Packagist,
  effect-system is experimental and PHP 8.4+ only, Phauthentic's `composer.json` has no
  `require`/`license`, and strict-rules 2.1.3 pins `phpstan/phpstan: ^2.3`.

**Coexistence (documentation, not dependency).** Users can install shipmonk, strict-rules or
Phauthentic next to this package. Their duplicate-diagnostic risks:

| Other rule | Overlaps with | Guidance |
|---|---|---|
| shipmonk `enforceReadonlyPublicProperty` (`shipmonk.publicPropertyNotReadonly`) | `functional.requireReadonly` (public typed props) | Disable it for namespaces checked here |
| Phauthentic `ClassMustBeReadonlyRule` / `ForbiddenAccessorsRule` | `requireReadonly` / `noSetter` | Avoid overlapping regexes on the same namespaces |
| shipmonk `shipmonk.unsettingClassProperty` | `explicitMutation` (`unset($this->prop)`) | Narrow overlap; document it in P1 |
| strict-rules `property.dynamicName` | `explicitMutation` (`$this->{$name}`) | Narrow overlap; document it in P1 |

Following the research recommendation, P1 should add an integration test that runs at
least one of these packages next to our preset.

To keep our own package from being auto-enabled, `packages/rules/composer.json` is
`"type": "library"` with no `extra.phpstan`. Users must include a preset explicitly.

## (b) Compatibility (verified)

| Item | Verified value |
|---|---|
| PHP (primary) | 8.4.28 (cli, NTS) |
| PHP (secondary) | 8.3.6 (cli). This build has no `mbstring`, so PHPUnit can't run. The real `phpstan` binary E2E and the `--no-dev` attribute check both pass on it. |
| Composer | 2.11.3 |
| PHPStan, latest at the time | **2.4.0**: full suite green (44 tests) |
| PHPStan, lowest supported | **2.1.18** (`composer update --prefer-lowest`): full suite green (44 tests) |
| PHPUnit | 11.5.58 (latest), 11.5.50 (lowest) |
| Self-analysis | `phpstan analyse` at `level: max` + bleedingEdge on `src/` and `tests/`: 0 errors |

**Discrepancy with the task's `phpstan/phpstan: ^2.0` (adapted):** the constraint is
**`^2.1.18`**. With `--prefer-lowest`, PHPStan 2.0.0 was run and failed:

- `ClassPropertyNode::hasHooks()` does not exist in 2.0.0.
- 2.0.0 rejects the `expandRelativePaths:` config section ("Found section 'expandRelativePaths'
  in configuration, but corresponding extension is missing").

I bisected by reading the released phars. `expandRelativePaths` first appears in **2.1.18**
(it is absent in 2.1.0–2.1.17). That is the binding constraint. 2.1.17 was not run; only its
phar contents were inspected.

The first 2.1.18 run also showed that `ClassPropertyNode::getAttrGroups()` and
`getOriginalNode()` only exist since 2.2/2.3. The rule now reads attributes through the
`@api` `PhpPropertyReflection::getAttributes()` instead, which exists in 2.1.18. This keeps
the floor at 2.1.18 and follows §7 ("use Scope/Reflection to resolve attributes").

Design §1 targets PHP 8.3+. The rules package uses typed class constants (`public const
string`), so it needs PHP 8.3. The attributes package uses only PHP 8.2 features, but it
declares `^8.3` to match.

## (c) Packaging

- **Monorepo now, split packages at publish** (design §3, §7):
  - `packages/attributes`: `phpstan-functional/attributes`. PSR-4 `PhpstanFunctional\Attribute\`, requires only `php: ^8.3`.
  - `packages/rules`: `phpstan-functional/rules`. PSR-4 `PhpstanFunctional\`. Requires `phpstan/phpstan: ^2.1.18` and `phpstan-functional/attributes`. During development it gets the attributes package through a Composer `path` repository.
- **Users** put `attributes` in `require` (the attributes stay in production code) and `rules`
  in `require-dev`. A consumer project with exactly that layout was **verified**:
  - `composer install --no-dev` installs only `phpstan-functional/attributes`, with no PHPStan.
  - `#[Mutable]`/`#[Mutates]` resolve through autoload, and `ReflectionAttribute::newInstance()` works.
  - PHP rejects `#[Mutable]` on a method ("cannot target method (allowed targets: property)").
  - Omitting `reason` raises `ArgumentCountError`.
  - All of this passes on PHP 8.4.28 and on 8.3.6.
- With dev dependencies installed, the same consumer used the preset path from design §3,
  `vendor/phpstan-functional/rules/presets/recommended.neon`, and got
  `functional.requireReadonly` errors from the real binary (**verified**).
- Attribute targets: `Mutable` is `TARGET_PROPERTY` only. Parameter targets are deferred to
  Next (§6.2). `Mutates` is `TARGET_METHOD`. Both take a required `string $reason`. Checking
  that the reason is non-empty and a literal belongs to `functional.invalidMutable` (P1).
- Before publishing, replace the monorepo's `"phpstan-functional/attributes": "@dev"` (path
  repository; `composer validate` warns that it is unbound) with a real version constraint.
- Before publishing, add `.gitattributes` `export-ignore` for `tests/` and similar paths.
  Composer's path repository mirrors the whole directory, so its install is not a faithful
  preview of a dist archive.

## (d) Probe results: §5.2 (explicitMutation) is feasible with public APIs

The test-only probe is `packages/rules/tests/Probe/WriteNodeProbeRule.php`. It listens on
every `Node` and contains a small `WriteTargetExtractor` prototype (`rootThisProperty()` + `targetsOfAssignVar()`). Its output is locked
down by `WriteNodeProbeTest`. The results were identical on 2.1.18 and 2.4.0.

| Write form | Node a rule receives | Prototype's root target |
|---|---|---|
| `$this->count = 1` | `Expr\Assign` | `$this->count` |
| `$this->count += 1` | `Expr\AssignOp\Plus` | `$this->count` |
| `++$this->count` / `$this->count--` | `Expr\PreInc` / `Expr\PostDec` (and `PostInc`/`PreDec`) | `$this->count` |
| `$this->items[] = 1`, `$this->items['a']['b'] = 2` | `Expr\Assign` whose var is a chain of `ArrayDimFetch` | `$this->items` (after unwrapping the dims) |
| `unset($this->items[0])` | `Stmt\Unset_` | `$this->items` |
| `[$this->x, $this->y] = $values` | **one** `Expr\Assign` whose var is a `List_` | `$this->x`, `$this->y` (after walking the items) |
| `$this->maybe ??= 0` | `Expr\AssignOp\Coalesce` | `$this->maybe` |
| `$this->{$name} = 1` | `Expr\Assign` | dynamic (name is not an `Identifier`) |
| `$this->child->prop = 1` | `Expr\Assign` | nested (the root is not `$this->prop`) |
| `$ref = &$this->count` | `Expr\AssignRef` whose *var* is `$ref` | not a property write (§5.4 noReference territory) |

Findings:

1. Every §5.2 form is dispatched to rules as an ordinary php-parser node. A
   `WriteTargetExtractor` over `Assign | AssignOp | PreInc | PostInc | PreDec | PostDec | Unset_`
   that unwraps `ArrayDimFetch` and recurses into `List_`/`Array_` covers the whole MVP table.
   It needs nothing beyond php-parser's AST and `Scope`.
2. PHPStan also emits a virtual `PHPStan\Node\PropertyAssignNode` for every written property,
   including `unset()` and each destructured element. **It is not `@api`**: PHPStan's own
   `phpstanApi.*` rules flag it as outside the backward-compatibility promise. **Decision:**
   explicitMutation must not depend on it.
3. **Closures:** inside `function () {}` and `fn () =>`, `Scope::getFunctionName()` and
   `Scope::getFunction()` still return the *enclosing method*. That method's `#[Mutates]` is
   therefore visible from inside the closure, through `getFunction()->getAttributes()`. Only
   `Scope::isInAnonymousFunction()` distinguishes the two. The rule must check it explicitly
   to implement §5.2's "closures do not inherit the permission". The probe locks this down.
4. **#[Mutates] lookup:** `Scope::getFunction()->getAttributes()` returns resolved attribute
   names (`@api`, available in 2.1.18).
5. **Traits:** trait members are analysed **once per using class**. The class reflection is the
   *using* class, `Scope::isInTrait()` is true and `ClassPropertyNode::isDeclaredInTrait()` is
   true. So one trait property produces one `requireReadonly` error per using class. In the
   real binary these show as "trait.php (in context of class X)". P1 should decide whether
   to deduplicate.
6. **RuleTestCase pitfall (verified):** if fixture classes and traits are not autoloadable,
   RuleTestCase skips trait bodies *silently* and reports nothing. The real binary does
   analyse them. Fixtures are therefore in `autoload-dev.classmap`.
7. **PHP 8.4 property hooks:** these parse and analyse without problems. `ClassPropertyNode`
   exposes `hasHooks()`/`getHooks()`/`isVirtual()`. Hook bodies are analysed with
   `getFunctionName()` = `$name::set` and `getFunction()->isPropertyHook()` = true. Writes to
   the backing store inside a hook (`$this->name = ...`) arrive as normal `Assign` nodes.
   explicitMutation in P1 needs a policy for them; treating them as their own property's
   setter is the obvious candidate.

### requireReadonly behaviour fixed by this spike (§5.1)

- Each declared property and each promoted constructor parameter produces exactly one
  `ClassPropertyNode`, so there is no double report for promoted properties (tested).
  `private int $a, $b;` gives two diagnostics on the same line.
- A property counts as readonly if any of these holds:
  - it is native `readonly`;
  - its class is `readonly`;
  - it has PHPDoc `@readonly`, or its class has `@immutable`, **without**
    `@phpstan-allow-private-mutation`.
- PHPDoc pitfall: for promoted properties, `ClassPropertyNode::isReadOnlyByPhpDoc()` reflects
  the *constructor's* docblock, not the parameter's own `@readonly`. The rule therefore also
  consults `ClassReflection::getNativeProperty()->isReadOnlyByPhpDoc()` (`@api`), which does
  resolve it (tested).
- `#[Mutable]` is matched by its resolved FQCN, so alias imports and FQCN usages are accepted,
  while a foreign `\Other\Mutable` is not (tested). Static properties are skipped; they are
  `mutableStaticState`'s job.
- **PHP 8.4 hooks (adaptation):** PHP forbids `readonly` on any hooked property, even inside
  a `readonly class` ("Hooked properties cannot be readonly"; verified with `php -l`).
  - *Virtual* hooked properties have no backing storage and are not reported.
  - *Backed* hooked properties are reported, and `#[Mutable]` is the only way to satisfy them.
  - `public private(set)` (asymmetric visibility) is reported like any other mutable property.
- Message: `Property App\Domain\Counter::$plain must be readonly or explicitly marked #[Mutable].`
  Identifier: `functional.requireReadonly`. Anonymous classes are reported as
  `class@anonymous::$x`.

## (e) Configuration, NEON escaping, and open risks

### Verified

- `config/services.neon` registers the rule with the `phpstan.rules.rule` tag. It also
  declares `parametersSchema` for `functional: structure([includeNamespaces, excludeNamespaces,
  excludePaths])`, each a `listOf(string())`. `presets/recommended.neon` includes it.
- The schema rejects a wrong type ("expects to be list") and an unknown key ("did you mean
  'includeNamespaces'?"). Both are tested through the real binary.
- **NEON escaping (design discrepancy, adapted):** the §3 example `'App\\Domain\\'` is
  *single-quoted*. NEON single-quoted strings have no escapes, so PHPStan's bundled
  nette/neon decodes it to the literal `App\\Domain\\`, with **doubled** backslashes. Decoder
  output:

  | NEON input | Decoded value |
  |---|---|
  | `'App\\Domain\\'` | `App\\Domain\\` |
  | `'App\Domain\'` | `App\Domain\` |
  | `"App\\Domain\\"` | `App\Domain\` |
  | `App\Domain` | `App\Domain` |

  Without handling, the documented example would silently match nothing. The smallest fix
  keeps the config shape: `ScopeFilter` collapses runs of backslashes, which is lossless
  because namespaces have no empty segments. Both the §3 spelling and `'App\Domain'` are
  tested end-to-end and give identical results. P1 docs should recommend `'App\Domain'`.
- **Relative `excludePaths`:** PHPStan does not resolve relative paths in custom parameters by
  default. `services.neon` therefore registers `'[parameters][functional][excludePaths][]'`
  in the `expandRelativePaths` config section, so entries resolve against the declaring
  config file. Verified in both directions:
  - running from a different working directory still excludes the path;
  - with the section removed, the excluded file leaks into the results.
  `%currentWorkingDirectory%` is only the fallback base for paths that are still relative.
- Scope is decided by the code's *lexical* namespace (`Scope::getNamespace()`) and file.
  Namespace matching respects `\` boundaries and is case-insensitive. An empty include
  list means everything, including the global namespace. Exclusions win. An entry of `''`
  or `\` is ignored rather than read as "global only".
- The fixture project (`tests/Integration/fixture-project`) runs at `level: 8` and produces
  only the two expected `functional.requireReadonly` errors, with no core noise.

### Open risks / unverified

- **No CI matrix yet:**
  - PHPUnit was not run on PHP 8.3 (no `mbstring`).
  - PHP 8.5 was not tested.
  - No PHPStan versions between 2.1.18 and 2.4.0 were run.
- **`expandRelativePaths` as an extension mechanism:** it works and is defined in PHPStan's
  own `parametersSchema.neon`, but I found no extension-developer documentation for it. If
  PHPStan removes it, the fallback is cwd-relative resolution, which is weaker. Watch it in
  the CI matrix.
- The `PropertyAssignNode` (non-`@api`) behaviour above is recorded for information only.
  Nothing shipped depends on it.
- Not exercised in this spike: baseline/ignore interplay, combination with the other rule
  packages from (a), `#[Mutable]` with an empty or non-literal reason (`invalidMutable`, P1),
  the §10 performance target, and enum/interface edge cases.
- **Trait duplication:** one trait property gives N errors for N using classes. Acceptable
  for P0; P1 should decide.
- **PHPStan 2.4 output preamble:** in this environment PHPStan 2.4.0 writes an "Instructions
  for interpreting errors" block to stderr. The integration test only parses the JSON line
  on stdout, so it is unaffected.
- The package name `phpstan-functional/*` is still unverified on Packagist, as in the design.

## Addendum (2026-12-06): P0 review findings closure

Follow-up closure of the five findings from [codex-review-p0.md](../research/codex-review-p0.md):

1. **§14 empirical OSS verification (Blocker closed):** Installed `shipmonk/phpstan-rules` `4.4.1`, `phpstan/phpstan-strict-rules` `2.1.3`, and `phauthentic/phpstan-rules` `1.10.0` from Packagist alongside `phpstan-functional/rules` on PHP 8.4.28 / PHPStan 2.4.0 in a temporary scratch project (deleted after capture) and ran a minimal fixture (`OssCheck\Sample`) with a mutable static property, non-readonly public property, and setter. Recorded commands, versions, and JSON output in [docs/research/oss-live-check.md](../research/oss-live-check.md):
   - Standalone: `shipmonk` emitted only `shipmonk.publicPropertyNotReadonly`; `phpstan-strict-rules` emitted 0 errors; `phauthentic` (`ClassMustBeReadonlyRule` + `ForbiddenAccessorsRule`) emitted `phauthentic.architecture.classMustBeReadonly` and `phauthentic.architecture.forbiddenAccessors`; none covered static properties.
   - Combined with `presets/recommended.neon`: `shipmonk` duplicated the public-property diagnostic (`functional.requireReadonly` + `shipmonk.publicPropertyNotReadonly`); `phauthentic` duplicated the setter diagnostic (`functional.noSetter` + `phauthentic.architecture.forbiddenAccessors`) and overlapped on readonly (`classMustBeReadonly` vs `requireReadonly`); `phpstan-strict-rules` emitted 0 duplicates.
   - Setting `shipmonkRules.enforceReadonlyPublicProperty.enabled: false` eliminated `shipmonk.publicPropertyNotReadonly` while keeping `functional.requireReadonly`. Note: ShipMonk's parameter is a global boolean (not per-namespace), so users wanting per-path suppression should use `ignoreErrors` on `shipmonk.publicPropertyNotReadonly`; `README.md` was updated accordingly.
2. **Probe isolation:** Removed `PHPStan\Node\PropertyAssignNode` from `tests/Probe/WriteNodeProbeRule.php` and `tests/Probe/WriteNodeProbeTest.php`, and removed the `phpstanApi.class` and `phpstanApi.method` ignore entries for that file in `phpstan.neon.dist` (retaining only the two `phpstanApi.instanceofAssumption` ignores for `ClassPropertyNode` and `PhpMethodFromParserNodeReflection`). All §5.2 feasibility assertions now rely strictly on php-parser AST nodes and PHPStan `@api` types; the historical non-`@api` `PropertyAssignNode` observation remains recorded in §(d) 2 above for reference.
3. **Arrow-function `#[Mutates]` visibility:** Added `$arrow = fn (): int => $this->count++;` inside `Probe\Writes::annotated()` (`tests/Fixtures/Probe/writes.php`) and pinned its diagnostics in `WriteNodeProbeTest`. Confirmed that inside an arrow function, just as inside a regular closure, `Scope::getFunction()` still returns the enclosing `#[Mutates]` method (`function-has-Mutates`) while `Scope::isInAnonymousFunction()` is `true` (`closure=yes`), confirming the claim in §(d) 3 for both closure forms.
4. **`ScopeFilter` globbing and leading `//` normalization:** Documented in `ScopeFilter` and `README.md` that `fnmatch()` intentionally runs without `FNM_PATHNAME` (matching PHPStan's `FileExcluder`, so `*` crosses `/`, e.g. `src/Legacy/*` excludes nested subdirectories as well as direct children). Documented why `normalizePath()` collapses leading `//` to `/` (matching PHPStan's `FileHelper::normalizePath()`, harmless on Linux where `//` equals `/`, and symmetric across both sides for UNC paths), and added unit tests in `ScopeFilterTest` pinning `src/Legacy/*`, `src/Legacy/*.php`, `?`, `//`, and Windows UNC inputs.
5. **Invalid namespace entries rejected loudly:** Replaced the earlier silent-skip behavior in §(e) for `''` / `\` entries in `includeNamespaces` and `excludeNamespaces`. `config/services.neon` now validates every entry against `pattern('.*[^\\\s].*')` at config-load time, and `ScopeFilter::__construct` throws `\InvalidArgumentException` naming the parameter and offending value if constructed directly with an empty, whitespace-only, or backslash-only entry. Valid spellings including NEON single-quoted `'App\\Domain\\'` continue to work and are covered by unit and binary integration tests.
