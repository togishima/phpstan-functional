# functional.hiddenMutation (experimental)

State changes hidden behind method calls and child objects (design §6.4, ADR 0002
Narrowed-Go). **Off by default and in `recommended.neon` / `strict.neon`; enabled by
`presets/experimental.neon`.**

> **This rule needs the whole program.** It decides a call by what the called method does,
> including what *that* method calls, across files. Results are complete only when PHPStan
> analyses directories. When PHPStan is given only files (for example
> `phpstan analyse src/Order.php`, or an editor/pre-commit integration that passes changed
> files), the rule **only uses what is in the same file** and silently skips everything that
> depends on another file. See [Single-file analysis](#single-file-analysis).

## What it detects

Methods are mutation-free unless they carry `#[Mutates]` (the project's default contract;
there is no separate `#[Pure]` attribute). This rule reports, **at the caller**:

| Form | Example | Reported when |
|---|---|---|
| Call to a mutating method on `$this` state | `$this->recalculate()`, `$this->child->increment()`, `$this->items[0]->bump()`, `$this->maybe?->bump()` | the target method mutates (see below) |
| Same through `self::`, `static::`, `parent::` | `parent::touch()` | the target is a non-static method that mutates |
| Write through a child object | `$this->child->qty = 1`, `+=`, `++`/`--`, `$this->items[0]->qty = 1`, destructuring, `unset`, foreach targets | always |

…if the calling method has no `#[Mutates]`, or if the site is inside a closure or arrow
function (closures do not inherit `#[Mutates]`, even inside a `#[Mutates]` method).

A method **mutates** when any of these holds:

1. it has `#[Mutates]` (presence; the reason is validated by
   [invalidMutable](functional.invalidMutable.md));
2. its body writes `$this`-rooted state: a direct write (`$this->count++`,
   `$this->items[] = 1`, `unset($this->x)`) or a child-object write;
3. it calls a method that mutates, as above (transitively, any depth).

Writes and calls in the constructor and inside closures do not make a method mutate (the
constructor initializes; a closure may run later or never). The closure itself is reported.

Example messages:

```
Call to $this->mid->step() in App\Top::entry() mutates state through App\Mid::step() -> App\Counter::increment() (#[Mutates]), but App\Top::entry() is not marked #[Mutates].
Call to $this->recalc() in App\Cart::helperCall() mutates state through App\Cart::recalc() (writes $this->total), but App\Cart::helperCall() is not marked #[Mutates].
Mutation of $this->item->qty in App\Cart::nestedWrites() changes another object's state, but App\Cart::nestedWrites() is not marked #[Mutates].
Call to $this->item->bump() inside a closure in App\Cart::closures() mutates state through App\Item::bump() (#[Mutates]); closures do not inherit #[Mutates].
```

The chain lists the methods from the called one down to the first method that mutates by
itself, and why (`#[Mutates]` or the write it contains). It is a shortest chain; each
unmarked method on the way is reported at its own call site as well.

## Allowed

- The calling method has `#[Mutates]` (outside closures).
- The constructor body (same policy as [explicitMutation](functional.explicitMutation.md)):
  `$this->init()`, `$this->child->setUp()`, `$this->child->x = 1` in `__construct` are not
  reported. Closures inside the constructor are.
- Calls to methods that do not mutate (getters, computations), any depth, including
  recursion and mutual recursion (`a() <-> b()`), which terminates.

## Ownership (no double reporting)

| Diagnostic | Rule |
|---|---|
| Direct write `$this->prop = ...` (at the write) | [explicitMutation](functional.explicitMutation.md) |
| `$param->m()` / `$param->x = 1` | [immutableParameter](functional.immutableParameter.md) |
| `$this->child->x = &$y` | [noReference](functional.noReference.md) |
| The *caller* of a mutating method; child-object writes | **hiddenMutation** |

So an unannotated `recalc()` that writes `$this->total` gets one explicitMutation error at
the write, and each unannotated caller of `recalc()` gets one hiddenMutation error at the
call. Child-object writes are listed as "not analysed" by explicitMutation and are owned
here. Each source node is reported once (PHPStan also visits a virtual method call for
every `?->` call; it is folded into one error). Like explicitMutation, a trait method is
analysed once per using class.

## Single-file analysis

PHPStan tells collector-based rules whether only files (no directories) were passed
(`CollectedDataNode::isOnlyFilesAnalysis()`). In that mode this rule decides **each file
on its own collected data only**:

- calls to methods declared in another file are ignored, even when that method has
  `#[Mutates]` and even when the other file was passed too;
- a same-file method that mutates only through another file does not count as mutating;
- same-file findings (calls within the file, child-object writes, closures) are still
  reported.

This makes a file's result independent of which other files are analysed in the same run,
at the cost of missing cross-file findings. Run a directory analysis (CI) for the full
result. In a directory analysis, methods declared outside the analysed paths (e.g.
`vendor/`) count only through their own `#[Mutates]` attribute.

The result-cache behaviour was checked with the real binary: re-runs on a warm cache give
identical errors, and making a callee pure in another file removes the caller's
cross-file finding although the caller's file did not change
(`tests/Integration/HiddenMutationSingleFileTest.php`).

## mutation-free is not pure

This rule checks **mutation-free** (no change to object state reachable from `$this`). It
does not check **pure** (no I/O, time, randomness, globals): `$this->logger->info()`,
`time()`, `file_put_contents()` are not reported unless the called method is marked or
detected as mutating. For effect tracking see `dave-liddament/phpstan-effect-system`
(docs/research/p3-effect-system-check.md for compatibility limits).

## Not analysed

Fail-open: these are silent.

| Case | Why |
|---|---|
| Dynamic calls `$this->{$m}()`, `$this->child->{$m}()`, `$fn()`, `call_user_func` | no static target |
| Receivers typed `mixed`, `object` or unresolvable | no method reflection |
| Calls on call results `$this->child()->bump()`, `$alias = $this; $alias->m()` | only `$this`-rooted property/array paths are followed; no alias analysis |
| Interface/abstract calls when the declaration lacks `#[Mutates]` (`Repo::save()` while `InMemoryRepo::save()` has it) | implementations are never guessed; only the resolved declaration counts. Mark the interface method `#[Mutates]` to propagate. |
| Arguments: `$this->helper($this->child)` where `helper()` mutates its parameter | parameter contracts belong to immutableParameter (`#[Mutable]` parameters) |
| Locally created objects `$x = new Item(); $x->bump();` | not `$this` state |
| `ArrayAccess` children `$this->collection['k'] = 1` | treated as a direct write of `$this->collection` (explicitMutation) |
| Static methods and static state | [mutableStaticState](functional.mutableStaticState.md) |
| Property hooks (as callers or callees) | hooks are not method calls |
| `__call` / `__set` magic, Reflection, `Closure::bind` | not statically visible |
| Cross-file propagation in files-only runs | see above |

## Configuration

`functional.rules.hiddenMutation` defaults to `false` in `config/services.neon` and is
not enabled by `presets/recommended.neon` or `presets/strict.neon`. Include
`presets/experimental.neon`, or enable it explicitly:

```neon
parameters:
    functional:
        rules:
            hiddenMutation: true
```

`functional.includeNamespaces` / `excludeNamespaces` / `excludePaths` decide where errors
are **reported**; methods outside them are still collected so propagation through them
works (an in-scope caller of an out-of-scope method that mutates is reported).

## Cost

The collector looks at every node and resolves the receiver type of every `$this`-rooted
call; the rule runs one breadth-first search over the collected call graph. Measured only
together with the other experimental rules on the generated 10k-line fixture
([p3-note.md](../p3-note.md#performance-design-10)); not measured on a real codebase.
