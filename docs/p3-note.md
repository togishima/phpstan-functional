# P3 note: experimental rules and preset / v0.3

- Date: 2026-12-07
- Scope: design §11 P3, built on [P2](p2-note.md) and the binding verdicts of
  [ADR 0002](adr/0002-p3-experimental-feasibility.md) (all three rules: Narrowed-Go).
- Environment: PHP 8.3.37, 8.4.28, 8.5.13, 8.6.0; PHPStan 2.4.0 (installed) and 2.1.18
  (floor, `--prefer-lowest` scratch copy); PHPUnit 11.5.58. One 4-CPU Linux machine.

## Result

| Unit | Deliverable | State |
|---|---|---|
| P3-1 | Feasibility probes, ADR 0002, live `phpstan-effect-system` check | [ADR 0002](adr/0002-p3-experimental-feasibility.md), [p3-effect-system-check.md](research/p3-effect-system-check.md) |
| P3-2 | `functional.noReassignment` | [rule page](rules/functional.noReassignment.md) |
| P3-3 | `functional.deepImmutability` | [rule page](rules/functional.deepImmutability.md) |
| P3-4 | `functional.hiddenMutation` | [rule page](rules/functional.hiddenMutation.md) |
| P3-5 | `presets/experimental.neon`, README "Experimental rules", docs index, performance, verification matrix | this note |

No rule took the "research note only" exit (§14): no `docs/research/p3-*.md` exit note was
written.

## Interpretations (P3-5)

1. **The experimental preset layers on strict.** `presets/experimental.neon` includes
   `strict.neon` (which includes `recommended.neon`) and sets only
   `functional.rules.noReassignment`, `deepImmutability` and `hiddenMutation` to `true`.
   `SampleProjectTest::testExperimentalPresetFlipsOnlyTheExperimentalSwitches` compares the
   resolved parameters (`phpstan dump-parameters --json`) of strict and experimental: the
   only differences are those three keys (`false` → `true`), apart from the lists of
   included config files. Recommended and strict keep all three `false`.
2. **No other behaviour changes**, including `reportUnknownTypes: true` inherited from
   strict. `testExperimentalPresetAddsOnlyExperimentalFindings` checks that the analysis
   result under experimental, minus the three experimental identifiers, is identical to
   the result under strict.
3. **Consequence: `deepImmutability` is mostly shadowed inside the preset.** By its
   documented boundary it never reports a property that `noMutablePropertyType` reports.
   With `reportUnknownTypes: true` that rule reports every Unknown property, and it sees
   every generic property (`Box<DateTime>::$value` is `T`) as Unknown. Measured on the
   rule's own fixtures (`tests/Fixtures/DeepImmutability`, level 8):

   | Config | `noMutablePropertyType` | `deepImmutability` |
   |---|---|---|
   | strict | 67 | 0 |
   | experimental | 67 | **0** |
   | strict + `reportUnknownTypes: false` | 33 | 0 |
   | experimental + `reportUnknownTypes: false` | 33 | 22 |

   The preset was **not** changed to turn `reportUnknownTypes` off: that would be a
   behaviour change beyond the three switches, and it would hide the shallow Unknown
   findings strict users rely on. The README and the rule page say plainly that users who
   want the generic traces add `reportUnknownTypes: false`. The integration test pins both
   sides (generic property owned by `noMutablePropertyType` under the preset, by
   `deepImmutability` with the override, never both).
4. **The legacy sample project gets one new finding** under the experimental preset:
   `src/Legacy/Cart.php:45` (`$price = ...` inside `foreach ($prices as &$price)`) is a
   `noReassignment` (the foreach target is overwritten). It is expected and pinned.
5. **Toggles and baselines.** Each experimental rule can be switched off on top of the
   preset (removes exactly its identifier). A baseline generated under the preset absorbs
   every experimental finding, including the collector-based ones (`hiddenMutation`,
   maybe-assigned `noReassignment`), and a new partial-initialization reassignment in new
   code is still reported.
6. **`bench.php` takes a preset argument** (`php bench.php [runs] [parallel|single]
   [preset]`, default `recommended`), so the P1 method is unchanged for the old numbers.

## Performance (design §10)

Same method as [P1](p1-note.md#performance-design-10): the deterministic 9,850-line
fixture from `tests/Performance/generate.php`, level 8, `phpstan clear-result-cache` before
every run (cold full analysis), 5 runs per variant interleaved without/with, median
wall-clock time. "without" has no extension; "with" includes the named preset
(`php8.4 tests/Performance/bench.php 5 parallel|single <preset>`). PHP 8.4.28,
PHPStan 2.4.0, 4 CPUs, run sequentially on an otherwise idle machine.

| Mode | Preset | without: runs (s) | median | with: runs (s) | median | Errors | Overhead |
|---|---|---|---|---|---|---|---|
| parallel | recommended | 5.882, 3.873, 3.724, 3.595, 3.758 | 3.758 | 6.621, 4.023, 3.847, 4.414, 3.652 | 4.023 | 100 | **+7.1 %** |
| parallel | strict | 4.141, 3.805, 3.980, 3.574, 3.536 | 3.805 | 4.507, 3.953, 3.906, 3.782, 3.857 | 3.906 | 100 | **+2.7 %** |
| parallel | experimental | 4.196, 3.607, 3.583, 3.626, 3.693 | 3.626 | 4.832, 3.905, 3.890, 4.030, 4.238 | 4.030 | 210 | **+11.1 %** |
| single | recommended | 4.788, 4.148, 4.072, 4.130, 4.238 | 4.148 | 4.656, 4.228, 4.515, 4.312, 4.266 | 4.312 | 100 | **+3.9 %** |
| single | strict | 4.635, 4.199, 4.023, 4.232, 4.205 | 4.205 | 4.993, 4.219, 4.376, 4.277, 4.996 | 4.376 | 100 | **+4.1 %** |
| single | experimental | 4.717, 4.226, 4.223, 4.205, 4.172 | 4.223 | 5.164, 4.770, 4.584, 4.559, 4.581 | 4.584 | 210 | **+8.6 %** |

**Target (≤ 15 % median overhead) met for every preset and mode.** The experimental preset
is the most expensive (+8.6 % single, +11.1 % parallel), which leaves about 4 points of
headroom in parallel mode. No tuning was done.

Caveats (read before relying on these numbers):

- There is **one fixture**, written for the P1 rules. Strict reports the same 100 errors as
  recommended, so the P2 rules find nothing to report in it (their analysis still runs). The
  experimental preset adds 110 findings (210 total). The fixture has no deep generic graphs
  and no long cross-file call chains, so the worst cases of `deepImmutability` (graph walk
  per property, memo per property) and `hiddenMutation` (call-graph BFS) are not
  exercised.
- Run-to-run noise on this machine is about ±5 % (P1), with first-run outliers of
  ~6 s. recommended parallel measured +2.0 % / +2.7 % in P1 and +7.1 % here; the
  difference is within that noise (its first "with" run, 6.621 s, is such an outlier).
  The parallel experimental figure (+11.1 %) is close enough to 15 % that noise of this
  size could push a single session over it.
- Only PHP 8.4 / PHPStan 2.4.0 was benchmarked; memory was not measured.

## Verification matrix

MATRIX_PLACEHOLDER

## Left unverified / open

UNVERIFIED_PLACEHOLDER
