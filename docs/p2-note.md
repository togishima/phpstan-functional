# P2 note: type and parameter checks / v0.2

- Date: 2026-12-06
- Scope: design §11 P2, built on [P1](p1-note.md) and [ADR 0001](adr/0001-p0-feasibility.md).
- Environment: PHP 8.4.28 and 8.6.0, PHPStan 2.4.0 (installed), PHPUnit 11.5.58.
- Provenance: the rules, support classes, collectors, fixtures and rule tests were
  written by the first implementer (Claude Code), which hit a session limit before wiring,
  preset, docs and one test were done. The rest was finished in a second session; see
  "Resumed work" at the end.

## Result

| Deliverable | State |
|---|---|
| `functional.noMutablePropertyType` | `src/Rule/NoMutablePropertyTypeRule`, `src/Support/TypeMutabilityClassifier` (+ `Mutability`, `MutabilityKind`) |
| `functional.immutableParameter` | `src/Rule/ImmutableParameterRule` (named functions, methods, hooks), `ImmutableParameterClosureRule` + two Collectors (closures), `src/Support/ParameterMutationFinder` |
| `#[Mutable]` on parameters | `Attribute::TARGET_PARAMETER` in `packages/attributes`; `InvalidMutableParameterRule` validates it under `functional.invalidMutable`; `InvalidMutablePropertyRule` no longer reports parameters |
| Config | `config/services.neon`: `mutableTypes`, `immutableTypes`, `reportUnknownTypes`, `rules.noMutablePropertyType`, `rules.immutableParameter`, schema, conditional tags |
| Preset | `packages/rules/presets/strict.neon` (presets live next to `recommended.neon`, not at the repo root) |
| Docs | `docs/rules/functional.noMutablePropertyType.md`, `docs/rules/functional.immutableParameter.md`, updated `functional.invalidMutable.md`, README, CHANGELOG |

Recommended keeps both new rules **off** (design §4: "任意"). Strict includes recommended
and turns both on, plus `reportUnknownTypes`. Include one preset only: including both is a
PHPStan "included multiple times" error (found while writing the integration test, now in
the README).

## Interpretations

1. **Presets are opt-in per rule, not per preset layer.** `strict.neon` = recommended +
   `noMutablePropertyType` + `immutableParameter` + `reportUnknownTypes: true`.
2. **Unknown is an explicit outcome** (`MutabilityKind::Unknown`). Default is fail-open;
   `reportUnknownTypes` (strict) reports it with a different message ("cannot be shown to
   be immutable") so users can tell known-mutable from unproven.
3. **Immutable-class evidence rule** (documented in the rule page): not
   interface/abstract/trait, no `#[Mutable]` property, native `readonly class` or
   `final` + no dynamic properties + all properties readonly, and all property types
   classify as immutable. One structural level per class, cycles assumed immutable
   (greatest fixpoint) and cached only when no assumption was used. `readonly` alone is not
   deep immutability: `readonly class Event { DateTime $at }` is Mutable "via Event::$at".
4. **Denylist:** `DateTime`, `DateInterval`, `ArrayObject`, `ArrayIterator`,
   `SplDoublyLinkedList`, `SplHeap`, `SplPriorityQueue`, `SplFixedArray`, `SplObjectStorage`,
   `WeakMap`, `stdClass`. `DateTimeImmutable` and `DateTimeZone` are explicitly immutable.
   Matching uses `ObjectType::isSuperTypeOf()`, so subclasses count.
   `functional.immutableTypes` beats everything, `functional.mutableTypes` extends the
   denylist.
5. **Native `readonly` does not exempt a property** from noMutablePropertyType; the
   property-level exemption is `#[Mutable]`. Static and virtual hooked properties are
   skipped.
6. **PHPDoc types are used** (readable property type), so `@var list<DateTime>` is
   checked. PHPDoc `@readonly`/`@immutable` is never evidence.
7. **immutableParameter is name-based.** A reassigned parameter (`$p = clone $p`) is still
   the parameter. Documented as a false positive source.
8. **Only writes through an object count.** `$arrayParam[] = 1` and `$p = ...` change the
   function's own copy and are not reported (design: separate local reassignment from shared
   object mutation); `$arrayAccessObject['k'] = 1` is.
9. **By-reference passing (§5.4 Next)** is implemented using PHPStan's function and
   method signatures, so built-in functions (`sort`, `preg_match`, `array_push`) work.
   Named arguments are matched by name; unpacked arguments end the analysis.
10. **Contract-violation direction** (read-only parameter passed to a `#[Mutable]`
    parameter) is implemented for functions, methods, static methods and constructors with
    a single signature variant.
11. **Closures do not inherit `#[Mutable]`**: a closure capturing a `#[Mutable]` parameter
    and modifying it is reported. Closure parameters need `#[Mutable]` on the closure
    parameter itself. Implemented with Collectors because PHPStan reflection has no
    attributes for closure parameters; the join of closures and candidates is by source
    position.
12. **Property hook parameters** (`set(Item $value)`) are covered; described as
    `Holder::$item::set`.
13. **invalidMutable on parameters**: `#[Mutable]` is accepted, with the same reason
    contract as on properties, duplicates reported; `#[Mutates]` on a parameter is still
    an error ("it marks methods"). Promoted constructor parameters stay with the property
    rule (no double report).
14. **Rule split for invalidMutable** is now `InvalidMutablePropertyRule`,
    `InvalidMutatesMethodRule`, `InvalidMutableParameterRule`, all under the identifier
    `functional.invalidMutable`. Identifiers did not change.

## The failing test (`InvalidMutableRuleTest::testAttributeMisuse`)

**Root cause: stale test and fixture, not a rule bug.** The first implementer moved the
parameter checks out of `InvalidMutablePropertyRule` into the new
`InvalidMutableParameterRule` and made `#[Mutable]` valid on parameters, but the test still
composed only the two old rules and still expected the v0.1 "only properties ... are
supported" errors on fixture lines 111 and 112. The behaviour is the intended P2 one:

- the test now also runs `InvalidMutableParameterRule`;
- the fixture's `parameters()` method has a valid `#[Mutable]` parameter (no error), and
  error cases for `#[Mutates]` on a parameter, missing, blank and unresolvable reasons,
  duplicates, a closure, an arrow function and a plain function;
- every case is also covered by the `// E` marker cross-check.

While extending the fixture, the first draft used `self::REASON` where `REASON` belongs to
another class. The rule correctly reported it as unresolvable, which confirms that
parameter reasons are validated on the real constant type.

## Verified

See the final counts below (filled in from the actual runs).

- Rule tests with exact (line, identifier, message) lists and marker cross-check for both
  new rules, including: DateTime flagged, DateTimeImmutable ok, readonly class ok, union
  and array-shape cases, unknown not flagged by default and flagged with
  `reportUnknownTypes`, config-added FQCN flagged, immutable override, `#[Mutable]` exempt,
  out-of-scope namespace ignored, empty config entry rejected.
- Parameter fixtures for writes, `unset`, destructuring, foreach targets, `#[Mutates]`
  calls (including interface methods, nullsafe, union receivers), by-reference calls,
  named arguments, `#[Mutable]` contract violations (function, method, static, constructor),
  closures (captured, shadowed, nested), promoted parameters and property hooks.
- Integration with the real `phpstan` binary (`SampleProjectTest`):
  - the recommended preset does **not** report either new rule;
  - the strict preset reports both (and the MVP rules still behave as under recommended);
  - `reportUnknownTypes: false` and `rules.immutableParameter: false` overrides work on top
    of strict;
  - `functional.mutableTypes` / `immutableTypes` are accepted by the schema and applied.
- Self-analysis at level max with bleedingEdge: clean (3 errors found in the P2 code at the
  start of the resumed session and fixed: two over-narrow `@param` shapes in
  `ImmutableParameterClosureRule`, one `array_map` result passed as a list in
  `TypeMutabilityClassifier`).

## Left unverified / open

- **PHPStan 2.1.18 (the floor)** was not run for P2. The new code uses `ObjectType`,
  `TypeUtils::flattenTypes`, Collectors and `CollectedDataNode`, which exist there, but the
  suite was only run on 2.4.0. P1 noted the same self-analysis caveat on 2.1.18.
- **PHP 8.3 and 8.5** were not run.
- **Result cache with collectors:** the closure part of `immutableParameter` depends on
  Collector data. A warm-cache run after changing a single file was not tested.
- **Performance** of the P2 rules was not measured (the P1 benchmark does not enable them).
  `immutableParameter` listens on every `Node` and resolves callee reflection for every
  call; on large codebases this may cost noticeably more than the MVP rules.
- **Real-world false-positive rate** (e.g. frameworks, entities that are intentionally
  mutable) is unknown; the denylist and the evidence rule are conservative guesses.
- **Clean Composer install of the split packages** was not re-run for the attributes change
  (it only adds `Attribute::TARGET_PARAMETER`).
- **Coexistence** with shipmonk, strict-rules and Phauthentic was not re-run for the new
  rules.

## Resumed work (second session)

Found already done by the first implementer: both rules and all support classes, the
collectors, the attribute extension, `InvalidMutableParameterRule`, rule tests and fixtures
for both new rules (101 tests, 1 failing).

Completed in the second session: service wiring (`config/services.neon`: parameters,
schema, conditional tags for rules and collectors, services), `presets/strict.neon`, the
`InvalidMutableRuleTest` fix and fixture extension, strict/recommended integration tests,
the self-analysis fixes, the two rule pages, the invalidMutable page update, README,
CHANGELOG and this note. Before the wiring, the two new rules could not run from a user's
configuration at all (they were not registered), although their unit tests passed.
