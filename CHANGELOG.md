# Changelog

## Unreleased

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
