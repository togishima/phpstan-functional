# Changelog

## Unreleased

- v0.3 (P3): new `presets/experimental.neon` = `presets/strict.neon` plus the three
  experimental rules below (`functional.rules.noReassignment`, `deepImmutability`,
  `hiddenMutation` set to `true`); no other parameter differs from strict
  (integration-tested via `phpstan dump-parameters`). Experimental rules may change or be
  removed in any release. Within this preset `deepImmutability` is mostly shadowed by
  `noMutablePropertyType` + `reportUnknownTypes` (see README "Experimental rules").
  `tests/Performance/bench.php` takes an optional preset argument. Performance of every
  preset and the PHP 8.3–8.6 × PHPStan 2.1.18/2.4.0 matrix are in docs/p3-note.md.

- P3 (experimental): `functional.hiddenMutation` — state changes hidden behind calls,
  reported at the caller: a call on `$this` state (`$this->helper()`,
  `$this->child->increment()`, `self::`/`static::`/`parent::`) from a method without
  `#[Mutates]` (or from any closure) whose target has `#[Mutates]`, writes `$this` state, or
  transitively calls such a method; the message shows the call chain
  (`Top::entry() -> Mid::step() -> Counter::increment()`). Also writes through child objects
  (`$this->child->prop = 1`). Whole-program analysis via a Collector and
  `CollectedDataNode`; recursion terminates. **When PHPStan analyses only files, cross-file
  propagation is skipped entirely** (each file is decided on its own data), so single-file
  runs miss cross-file findings by design. **Off by default, in recommended and in
  strict**; enabled by `presets/experimental.neon` or
  `functional.rules.hiddenMutation: true`. Direct `$this->prop` writes stay with
  `functional.explicitMutation`, `$param` mutations with `functional.immutableParameter`.
  Checks mutation-free, not pure (I/O). See docs/rules/functional.hiddenMutation.md.

- P3 (experimental): `functional.deepImmutability` — classes that claim immutability
  (native `readonly class`, or `final` with only readonly properties) must be immutable
  through their whole object graph, with generic substitution (`Box<DateTime>` is reported
  with the path `Order::$box -> Box<DateTime>::$value`), cycle-safe memoization (mutual
  cycles are correct in either analysis order) and a depth cap for non-regular recursion
  (new `functional.deepImmutabilityMaxDepth`, default 16). Unknown types (interfaces,
  `Closure`, `mixed`, ...) are always reported. **Off by default, in recommended and in
  strict**; enabled by `presets/experimental.neon` or
  `functional.rules.deepImmutability: true`. Never reports a property that
  `functional.noMutablePropertyType` reports. See docs/rules/functional.deepImmutability.md.

- P3 (experimental): `functional.noReassignment` — reassignment of local variables and
  parameters (plain, compound, `++`/`--`, array writes and `unset` on the variable,
  destructuring and foreach overwrites, `use` variables in closures, loop-carried updates,
  writes after a partial initialization). If/else and try/catch split initialization and
  fresh per-iteration loop variables are allowed. **Off by default, in recommended and in
  strict**; enabled by `presets/experimental.neon` or
  `functional.rules.noReassignment: true`. Exemption is PHPStan's native
  `@phpstan-ignore functional.noReassignment`. Known fail-open gaps (partial initialization
  inside a loop body, values carried across iterations by a variable first assigned in the
  loop) are listed in docs/rules/functional.noReassignment.md. Disjoint from
  `functional.immutableParameter` (writes through objects vs writes to the variable).

- v0.2 (P2): two opt-in rules, **off** in the recommended preset and **on** in the new
  `presets/strict.neon`:
  - `functional.noMutablePropertyType`: properties (declared and promoted) holding known
    mutable types, with union/array/shape traversal, an evidence rule for immutable
    classes, and config `functional.mutableTypes`, `functional.immutableTypes`,
    `functional.reportUnknownTypes` (unknown types fail open unless enabled).
  - `functional.immutableParameter`: writes to parameters, `#[Mutates]` calls and
    by-reference passing on parameters, plus passing a read-only parameter to a
    `#[Mutable]` parameter; closures do not inherit `#[Mutable]`.
- **Changed:** `#[Mutable]` now also targets parameters (`Attribute::TARGET_PARAMETER`).
  `functional.invalidMutable` accepts it there and validates the reason; v0.1 reported it
  as a wrong target.
- New switches `functional.rules.noMutablePropertyType` / `immutableParameter`.
  See docs/p2-note.md.

- v0.1 MVP (P1): `functional.invalidMutable`, `functional.explicitMutation`,
  `functional.noSetter`, `functional.noReference`, `functional.mutableStaticState`;
  `functional.requireReadonly` now requires `#[Mutable]` properties to be private in the
  recommended preset (`functional.mutableMustBePrivate`).
- Per-rule switches `functional.rules.<rule>`. **Changed:** `config/services.neon` alone no
  longer enables any rule; include `presets/recommended.neon` (as documented since P0) or
  enable rules individually.
- Sample project, baseline coexistence and per-rule switch integration tests; performance
  smoke (`tests/Performance`). See docs/p1-note.md.

- P0 feasibility spike: `#[Mutable]` / `#[Mutates]` attributes, `ScopeFilter`,
  `functional.requireReadonly`, `recommended` preset, write-node probe. See ADR 0001.
