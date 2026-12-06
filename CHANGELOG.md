# Changelog

## Unreleased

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
