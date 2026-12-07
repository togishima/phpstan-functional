# functional.noReassignment (experimental)

A local variable or parameter is bound once (design §6.3). Writing to a variable that
already holds a value is reported; give the new value a new name instead.

**Experimental, off by default.** Not enabled by `presets/recommended.neon` or
`presets/strict.neon`; enabled by `presets/experimental.neon`. Or turn it on explicitly:

```neon
parameters:
    functional:
        rules:
            noReassignment: true
```

```php
function total(array $lines, bool $withTax): int
{
    $sum = 0;
    foreach ($lines as $line) {
        $sum += $line->amount;       // reported: loop-carried reassignment
    }

    $total = array_sum(array_map(fn ($l) => $l->amount, $lines));   // ok: bound once

    if ($withTax) {
        $rate = 1.1;
    } else {
        $rate = 1.0;                 // ok: if/else split initialization
    }

    return (int) ($total * $rate);
}
```

Feasibility and the design of the check are recorded in
[ADR 0002](../adr/0002-p3-experimental-feasibility.md) (verdict: Narrowed-Go).

## What it detects

In in-scope functions, methods, property hooks, closures and arrow functions, a write to a
plain variable that PHPStan's scope says is assigned already:

| Form | Example | Message (shortened) |
|---|---|---|
| Plain reassignment | `$a = 1; $a = 2;` | `Assignment to $a in f() reassigns variable $a.` |
| Compound assignment | `$a += 1`, `$s .= 'x'`, `$b ??= 1` (when `$b` is assigned) | `Compound assignment to $a ...` |
| Increment / decrement | `$a++`, `--$a`, `$xs[0]++` | `Increment of $a ...` |
| Array write on the variable | `$xs[] = 1`, `$xs['k'] = 1`, `$xs['a']['b'] = 1` | `Assignment to $xs[] in f() reassigns variable $xs.` |
| `unset` | `unset($xs['k'])`, `unset($a)` | `unset($xs[...]) in f() reassigns variable $xs.` |
| Destructuring overwrite | `[$x, $y] = ...; [$x, $z] = ...;` (only `$x` is reported) | `Assignment to $x ...` |
| Parameter reassignment | `function f(int $p) { $p = $p + 1; }`, `$arrayParam[] = 1` | `... reassigns parameter $p.` |
| foreach target that overwrites | `$v = 0; foreach ($xs as $v)`, `foreach ($m as $key => $value)` with `$key` assigned | `foreach target $v in f() reassigns variable $v.` |
| Loop-carried update | `$acc = 0; foreach (...) { $acc += $x; }`, `for (...; $i++)`, `while (...) { $n++; }` | `Compound assignment to $acc ...` |
| Second write in one loop iteration | `foreach (...) { $t = $x; $t = $x + 1; }` | `Assignment to $t ...` |
| Closures | a closure's own local written twice, a closure parameter, a `use ($x)` variable, an arrow function parameter or captured variable | `Assignment to $x in a closure in f() reassigns variable $x.` |
| Write after a partial initialization | `if ($c) { $v = 1; } $v = 2;` | `Assignment to $v in f() reassigns variable $v, which may already be assigned on another path.` |
| Pre-loop partial initialization overwritten in a loop | `if ($c) { $v = 1; } foreach (...) { $v = $x; }` | `..., which may already be assigned on another path.` |
| Reused foreach variable of an earlier loop | `foreach ($xs as $item) {} foreach ($ys as $item) {}` | `foreach target $item ..., which may already be assigned on another path.` |

The last row is deliberate: PHP has no block scope, so after the first loop `$item` still
holds its last value and the second loop overwrites it. Use distinct names.

`$a = 1; unset($a);` is reported so that `unset` cannot be used to reassign a name
(`unset($a); $a = 2;`).

## What is allowed

- First assignment of a variable (including `$x ??= 1` when `$x` is not yet assigned).
- **Mutually exclusive initialization:** `if/else` (every branch assigns once), `try`/`catch`
  when the `try` assignment is the last thing that can throw (`try { $v = f(); } catch (E) {
  $v = 0; }`). PHPStan reports the variable as unassigned on each branch.
  `try { $v = 1; f(); } catch (E) { $v = 2; }` **is** reported: `$v` is assigned when `f()`
  throws.
- **Fresh per-iteration variables:** a variable first assigned inside a loop body (or in a
  `while` condition such as `while (($line = next()) !== null)`) and assigned once per
  iteration. Nested loops are handled.
- A fresh `foreach` target (`foreach ($xs as $x)`, `foreach ($pairs as [$a, $b])`).
- A closure's local variable that shadows an outer name it does not capture.
- Writes through an object: `$order->status = 'x'`, `$arrayAccess['k'] = 1`. These are
  object mutation, not reassignment; see
  [functional.explicitMutation](functional.explicitMutation.md) and
  [functional.immutableParameter](functional.immutableParameter.md).

## Relation to functional.immutableParameter

The two rules are disjoint: `immutableParameter` reports writes *through an object* rooted
at a parameter (`$order->status = 'x'`, `$order->tags[] = 'x'`, `$arrayAccess['k'] = 1`,
by-reference passing, `#[Mutates]` calls); `noReassignment` reports writes *to the
variable itself* (`$order = clone $order`, `$arrayParam[] = 1`). The split is the same test
in both rules (does the written path go through an object?), and a test runs both rules on
one fixture to check that every write is reported exactly once.

`#[Mutable]` on a parameter does **not** exempt it from this rule: it permits modifying the
object the parameter refers to, not rebinding the parameter.

## Exemption: native ignore comments

PHP does not allow attributes on local variables, so there is no attribute exemption and no
custom comment syntax. Use PHPStan's own identifier-scoped ignore:

```php
for ($i = 0; $i < $n; $i++) { // @phpstan-ignore functional.noReassignment
    // ...
}

$a = 1;
// @phpstan-ignore functional.noReassignment
$a = 2;
```

`ignoreErrors` with `identifier: functional.noReassignment` and baselines work as usual.
Imperative `for` counters (`$i++`) are always reported; prefer `foreach (range(...))` or
suppress them.

## How it works

1. `NoReassignmentRule` looks at every write node and asks `Scope::hasVariableType()`. `yes`
   is reported directly.
2. `maybe` is ambiguous. Outside loops it means "assigned on some paths only" (a real
   reassignment). Inside loops, PHPStan's loop widening also makes a fresh per-iteration
   variable `maybe`, because it is assigned by the previous iteration.
   `PossibleReassignmentCollector` records the `maybe` writes; `LoopEntryCollector`
   records, for each `for`/`while`/`do`/`foreach`, the writes that repeat in the loop and
   whether each variable was assigned **when the loop was entered** (the scope PHPStan
   passes for the loop statement itself, which widening does not affect).
3. `NoReassignmentPossiblyAssignedRule` joins the two per file (by source position) and
   walks the enclosing loops from the innermost: assigned at entry → reported
   (loop-carried); unassigned at entry → allowed (fresh); maybe at entry → ask the next
   outer loop; no loop decides → reported.

Only `@api` PHPStan methods are used. Because step 3 runs in PHPStan's collected-data
phase, those diagnostics appear at the end of the run; ignore comments, `ignoreErrors` and
baselines apply to them like to any other error. Collectors only run when the rule is
enabled.

## Not analysed (fail-open)

These are known gaps, accepted to avoid writing a custom control-flow engine (design §2):

- **Partial initialization inside a loop body is not reported** when the variable is
  first assigned inside that loop:

  ```php
  foreach ($xs as $x) {
      if ($c) {
          $v = 1;
      }
      $v = 2;   // NOT reported (fail-open)
  }
  ```

  Inside the loop, `$v` is "maybe" both because of the `if` and because of the previous
  iteration, and the public Scope API cannot tell the two apart.
- **Values carried across iterations by a variable first assigned inside the loop** are
  not reported either, for the same reason:
  `foreach ($xs as $x) { if (isset($prev)) { ... } $prev = $x; }`.
  A variable assigned *before* the loop and updated inside it (the usual accumulator) is
  reported.
- Code after `extract()`, `$$name = ...`, `compact`-style dynamic access, or anything else
  that makes PHPStan assume any variable may exist: `maybe` writes there are not reported.
- Dynamic variable names (`$$name = 1`), reference assignment (`$b = &$a`; see
  [functional.noReference](functional.noReference.md)), writes through references,
  by-reference arguments (`sort($list)`, `preg_match($re, $s, $m)`), `catch (E $e)`
  rebinding an existing `$e`, `static $x` and `global $x` declarations themselves, and
  superglobals (`$_GET[...] = ...`). Ordinary writes to a `static`/`global` variable after
  its declaration are reported like any other reassignment.
- File-level code outside any function (its variables are globals).
- `list()` destructuring in `foreach` is checked once, on the `foreach` node (PHPStan 2.4's
  additional virtual assignment is skipped).
- Messages describe arrow functions as "a closure" (the Scope API does not distinguish
  them).
- The real-world false-positive rate has not been measured. Performance (one rule and one
  collector on every node, one collector per loop) was measured only together with the
  other experimental rules, on the generated 10k-line fixture
  ([p3-note.md](../p3-note.md#performance-design-10)).
