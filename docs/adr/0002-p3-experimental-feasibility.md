# ADR 0002: P3 experimental rules feasibility probes & binding verdicts

- Status: Accepted (P3-1 feasibility probes)
- Date: 2026-12-06
- Related: [design.md](../design.md) §4, §6.1, §6.3, §6.4, §7, §11 (P3), §14; [ADR 0001](0001-p0-feasibility.md); [p1-note.md](../p1-note.md); [p2-note.md](../p2-note.md); [p3-effect-system-check.md](../research/p3-effect-system-check.md)

## Context

Per [design.md](../design.md) §11-P3 and §14, each Experimental/Research rule (`functional.noReassignment`, `functional.deepImmutability`, `functional.hiddenMutation`) must undergo empirical PHPStan public-API (`@api`) verification on both PHPStan `2.4.0` and the `2.1.18` floor before any production P3 rule code or preset is written.

### Verified Environment & Test Totals

| Dimension | Verified Result |
|---|---|
| PHP | `8.4.28` (CLI, primary); `8.3.37` and `8.6.0` tested for `phpstan-effect-system` Composer constraints only |
| PHPStan 2.4.0 (`packages/rules`) | Full suite passes: **108 tests, 961 assertions** (104 P0+P1+P2 baseline + 4 P3 probe tests) |
| PHPStan 2.1.18 floor (`--prefer-lowest`) | Full suite passes identically: **108 tests, 961 assertions** |
| Self-analysis (`packages/rules/phpstan.neon.dist`) | `level: max` + `bleedingEdge.neon` on 62 files: **`[OK] No errors`**, zero new `phpstanApi.*` ignores |

All three probe rules and collectors use strictly `@api` PHPStan APIs and `php-parser` AST nodes only. No production rules, presets, `config/services.neon`, `packages/attributes`, or `packages/rules/phpstan.neon.dist` were modified.

---

## Decision Summary (Binding Verdicts)

| Rule | Verdict | Primary Mechanism (`@api`) | Key Constraint / Boundary |
|---|---|---|---|
| `functional.noReassignment` | **Narrowed-Go** | `Scope::hasVariableType()`, `Scope::isInAnonymousFunction()`, loop-entry scope vs loop-body write scan | PHPStan loop-widening marks loop-local variables `maybe` inside loop bodies; loop-entry scope disambiguates fresh loop bindings without a custom CFG engine, leaving loop-local partial-`if` overwrites fail-open. |
| `functional.deepImmutability` | **Narrowed-Go** | `Type::hasProperty()` / `Type::getProperty()`, `ClassReflection::getCacheKey()`, `dependsOnCycle`-aware memoization + `maxDepth` cap | `Type::hasInstanceProperty()`/`getInstanceProperty()` do not exist in PHPStan 2.1.18 (`Type::hasProperty()`/`getProperty()` exist in both 2.1.18 and 2.4.0 and resolve promoted generic properties, unlike `ClassReflection::getNativeProperty()`). |
| `functional.hiddenMutation` | **Narrowed-Go** | `Collector<Node, ...>` + `Rule<CollectedDataNode>`, `CollectedDataNode::isOnlyFilesAnalysis()`, fixed-point propagation | Closed-world AST/attribute propagation over explicit `#[Mutates]` and nested `$this->child->...` writes; skips cross-file propagation when `isOnlyFilesAnalysis()` is true; excludes dynamic calls/aliases and `pure`/I/O effects. |

---

## Probe 1: `functional.noReassignment` (§6.3 Scope / CFG Probe)

- **Probe rule:** [`ReassignmentScopeProbeRule.php`](../../packages/rules/tests/Probe/ReassignmentScopeProbeRule.php) (`Rule<Node>`, skipping `Expr\Assign` when `$node->expr instanceof VirtualNode`)
- **Fixture:** [`reassignment.php`](../../packages/rules/tests/Fixtures/Probe/reassignment.php)
- **Test:** [`ReassignmentScopeProbeTest::testReassignmentScope()`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) (63 probe assertions)

### Observed `@api` `Scope` Behavior (Identical on PHPStan 2.4.0 and 2.1.18)

| Scenario | Fixture Line(s) | Node Kind | `hasVariableType()` | `isInFirstLevelStatement()` | `isInAnonymousFunction()` |
|---|---|---|---|---|---|
| First straight-line assign `$a = 1` | `reassignment.php:14` | `Assign` | `no` | `yes` | `no` |
| Second assign `$a = 2`, `$a += 1`, `++$a`, `$a--` | `reassignment.php:15-16,19-20` | `Assign`, `AssignOp\Plus`, `PreInc`, `PostDec` | `yes` | `yes` | `no` |
| Coalesce assign `$b = null; $b ??= 1` | `reassignment.php:17-18` | `Assign`, `AssignOp\Coalesce` | `no`, then `yes` | `yes` | `no` |
| Local array init `$arr = [1]`, then `$arr[] = 2`, `$arr['k'] = 3`, `unset($arr['k'])` | `reassignment.php:22-25` | `Assign`, `Assign(dim)`, `Unset_` | `no`, then `yes` | `yes` | `no` |
| Destructuring `[$x, $y] = [1, 2]` then `[$x, $z] = [3, 4]` | `reassignment.php:27-28` | `Assign` | `$x:no,$y:no`, then `$x:yes,$z:no` | `yes` | `no` |
| Mutually exclusive `if/else` init (`$v = 1` vs `$v = 2`) | `reassignment.php:34,36` | `Assign` | `no` in both branches | `yes` | `no` |
| Partial `if` init then overwrite (`if ($cond) { $v = 1; } $v = 2;`) | `reassignment.php:45,47` | `Assign` | `no`, then `maybe` | `yes` | `no` |
| Mutually exclusive `try/catch` init (`$v = mayThrow()` vs `$v = 0`) | `reassignment.php:55,57` | `Assign` | `no` in both | `yes` | `no` |
| Pre-init `$a = 0` overwritten in `catch ($a = 1)` | `reassignment.php:65,69` | `Assign` | `no`, then `yes` | `yes` | `no` |
| Init in `try` (`$b = 1`) before throw, overwritten in `catch` (`$b = 2`) | `reassignment.php:73,76` | `Assign` | `no`, then `yes` | `yes` | `no` |
| `for ($i = 0; $i < 3; $i++)` counter | `reassignment.php:88` | `Assign`, `PostInc` | `$i=0: no`, `$i++: yes` | `yes` | `no` |
| Loop-local `$tmpFor = $i * 2` inside `for` | `reassignment.php:89` | `Assign` | **`maybe`** | `yes` | `no` |
| Loop-local `$tmpWhile = $n + 1` vs loop-carried `$n++` inside `while` | `reassignment.php:94-95` | `Assign`, `PostInc` | `$tmpWhile: maybe`, `$n++: yes` | `yes` | `no` |
| `foreach ($xs as $x)` fresh loop variable | `reassignment.php:99` | `ForeachVal` | **`no`** | `yes` | `no` |
| Loop-local `$tmpForeach = $x * 2` vs loop-carried `$acc += $tmpForeach` | `reassignment.php:100-101` | `Assign`, `AssignOp\Plus` | `$tmpForeach: maybe`, `$acc: yes` | `yes` | `no` |
| `foreach ($xs as $outer)` overwriting outer `$outer = 0` | `reassignment.php:104-105` | `Assign`, `ForeachVal` | `no`, then **`yes`** | `yes` | `no` |
| `foreach ($pairs as [$p1, $p2])` destructuring | `reassignment.php:110` | `ForeachVal` | `no` for both | `yes` | `no` |
| Pre-loop `if ($cond) { $maybeBefore = 1; }` overwritten in `foreach` | `reassignment.php:123,128` | `Assign` | `no`, then `maybe` | `yes` | `no` |
| Loop-local variable written twice in `foreach` (`$twiceInLoop`) | `reassignment.php:129-130` | `Assign`, `Assign` | `maybe` (1st), `yes` (2nd) | `yes` | `no` |
| Parameter reassignment `$p = $p + 1` | `reassignment.php:139` | `Assign` | `yes` | `yes` | `no` |
| Closure fresh `$local = 1; $local = 2; $cp = 3;` | `reassignment.php:150-152` | `Assign` | `no`, `yes`, `yes` | `yes` | `yes` |
| Closure `use ($captured)` write `$captured = 2` | `reassignment.php:158` | `Assign` | `yes` | `yes` | `yes` |
| Closure without `use` assigning outer name `$notCaptured = 2` | `reassignment.php:164` | `Assign` | `no` | `yes` | `yes` |
| Arrow function `fn (int $ap): int => ($ap = 1) + ($captured = 2)` | `reassignment.php:169` | `Assign` | `yes` for both | `no` | `yes` |

### Critical Findings for `functional.noReassignment`

1. **`Scope::hasVariableType()` handles branches, try/catch, closures, and parameters accurately:**
   - Mutually exclusive `if/else` and `try/catch` initializations both see `has=no`, whereas partial `if` overwrite sees `has=maybe` and pre-init `try/catch` overwrite sees `has=yes`.
   - Closures without `use ($x)` isolate outer names (`has=no`), while `use ($x)` and arrow-function implicit captures report `has=yes`.
   - Note that `Scope::isInFirstLevelStatement()` measures expression vs statement nesting (it is `yes` inside `if`/`for`/`foreach` blocks and `no` inside sub-expressions like `($ap = 1)`), so it is not a control-flow depth check.
2. **Loop-widening false-positive trap — and how `@api` loop-entry scope resolves it without a CFG engine:**
   - Inside `for`, `while`, and `foreach`, PHPStan's fixed-point loop widening causes single-assignment loop-local bindings (`$tmpFor`, `$tmpWhile`, `$tmpForeach`, `$_`, first write of `$twiceInLoop`) to report `hasVariableType()->maybe()`, identical to `$maybeBefore` (partially initialized before the loop and overwritten inside it).
   - However, at the `Stmt\Foreach_` node itself (`reassignment.php:99,105,110,127`), PHPStan provides the **pre-loop entry scope** where fresh loop targets report `has=no` and pre-loop variables report `has=yes` / `maybe`.
   - Therefore, checking `!$loopEntryScope->hasVariableType($name)->no()` on loop entry (`For_`, `While_`, `Do_`, `Foreach_`) cleanly distinguishes loop-carried variables (`$acc`, `$n`, `$outer`, `$maybeBefore`) from fresh loop-local variables (`$tmpFor`, `$tmpWhile`, `$tmpForeach`), while `has=yes` inside the loop body still catches `$twiceInLoop = $x + 1` on `reassignment.php:130` and `$i++` on `reassignment.php:88`.

### Verdict: **Narrowed-Go**

- **Supported scope:** Straight-line reassignments, compound `AssignOp`, `++`/`--`, local array dim/`unset` copy-on-write updates, destructuring overwrites, `if/else` and `try/catch` split initialization, partial-`if` and `try`-to-`catch` overwrites, parameter reassignment, closure/arrow-function locals and `use` captures, loop-carried mutations, pre-loop live variables overwritten in loops, and sequential double-writes inside a loop body.
- **Explicitly excluded (no custom CFG engine per [design.md](../design.md) §2):**
  - Loop-local partial-`if` overwrites (e.g., `if ($c) { $x = 1; } $x = 2;` entirely inside a loop body without `$x` live at loop entry) remain fail-open if `maybe` is exempted for loop-local variables.
  - Dynamic variable-variables (`$$name`), `extract()`, `global`, `static $x` locals, and reference aliases (`noReference` territory).
  - Imperative `for ($i = 0; ...; $i++)` loop counters are flagged as reassignments unless suppressed via native `// @phpstan-ignore functional.noReassignment`.

---

## Probe 2: `functional.deepImmutability` (§6.1 Generics, Cycles & SCCs)

- **Probe rule:** [`DeepImmutabilityProbeRule.php`](../../packages/rules/tests/Probe/DeepImmutabilityProbeRule.php) (`Rule<ClassPropertyNode>`, `MAX_DEPTH = 6`)
- **Fixtures:** [`deep_immutability.php`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php), [`deep_immutability_reverse.php`](../../packages/rules/tests/Fixtures/Probe/deep_immutability_reverse.php)
- **Tests:** [`DeepImmutabilityProbeTest::testGenericsCyclesAndUnknowns()`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L55-L66) and [`testMutualCycleReverseOrder()`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L68-L79)

### Strategy Comparison & Recursive Walk Results (Identical on 2.4.0 and 2.1.18)

- **Strategy A:** `$type->hasProperty($name)` -> `$type->getProperty($name, $scope)->getReadableType()`
- **Strategy B:** `$class->getNativeProperty($name)->getReadableType()`

| Property (`Holder` / `ReverseDirtyHolder`) | Line | Strategy A (`Type::getProperty`) | Strategy B (`getNativeProperty`) | Recursive Walker Verdict |
|---|---|---|---|---|
| `$boxMutable` (`Box<DateTime>`, promoted `@param T`) | `deep_immutability.php:155` | `DateTime` | `T` (unresolved!) | `mutable(Box<DateTime>::$value->DateTime)` |
| `$boxImmutable` (`Box<DateTimeImmutable>`) | `deep_immutability.php:158` | `DateTimeImmutable` | `T` (unresolved!) | `immutable(-)` |
| `$boxListMutable` (`Box<list<DateTime>>`) | `deep_immutability.php:161` | `list<DateTime>` | `T` (unresolved!) | `mutable(Box<list<DateTime>>::$value->DateTime)` |
| `$declaredBoxMutable` (`DeclaredBox<DateTime>`, `@var T`) | `deep_immutability.php:164` | `DateTime` | `DateTime` | `mutable(DeclaredBox<DateTime>::$value->DateTime)` |
| `$privateBoxMutable` (`PrivateBox<DateTime>`, `private` promoted) | `deep_immutability.php:167` | `DateTime` | `T` (unresolved!) | `mutable(PrivateBox<DateTime>::$value->DateTime)` |
| `$nestedMutable` (`Outer<Box<DateTime>>`) | `deep_immutability.php:170` | `Box<DateTime>` | `U` (unresolved!) | `mutable(Outer<Box<DateTime>>::$inner->Box<DateTime>::$value->DateTime)` |
| `$nestedImmutable` (`Outer<Box<DateTimeImmutable>>`) | `deep_immutability.php:173` | `Box<DateTimeImmutable>` | `U` (unresolved!) | `immutable(-)` |
| `$recursiveClean` (`Node<int>`) | `deep_immutability.php:176` | `int` | `T` (unresolved!) | `immutable(-)` |
| `$recursiveDirty` (`Node<DateTime>`) | `deep_immutability.php:179` | `DateTime` | `T` (unresolved!) | `mutable(Node<DateTime>::$value->DateTime)` |
| `$nonRegularClean` (`Wrap<int>` -> `Wrap<list<int>>`) | `deep_immutability.php:182` | `int` | `T` (unresolved!) | `depth-cap(...->Wrap<list<list<list<int>>>>::$value->depth>6)` |
| `$nonRegularDirty` (`Wrap<DateTime>`) | `deep_immutability.php:185` | `DateTime` | `T` (unresolved!) | `mutable(Wrap<DateTime>::$value->DateTime)` |
| `$cleanCycleA` (`CleanA <-> CleanB`) | `deep_immutability.php:187` | `CleanB\|null` | `CleanB\|null` | `immutable(-)` |
| `$dirtyCycleFromA` (`DirtyA -> DirtyB(DateTime) -> DirtyA`) | `deep_immutability.php:189` | `DirtyB\|null` | `DirtyB\|null` | `mutable(DirtyA::$b->DirtyB::$at->DateTime)` |
| `$dirtyCycleFromB` (`DirtyB -> DirtyA -> DirtyB`) | `deep_immutability.php:191` | `DateTime` | `DateTime` | `mutable(DirtyB::$at->DateTime)` |
| Reverse order (`ReverseDirtyHolder`: `DirtyB` then `DirtyA`) | `deep_immutability_reverse.php:13-14` | `DateTime`, `DirtyB\|null` | `DateTime`, `DirtyB\|null` | `mutable` for both (zero cache poisoning) |
| `$intersection` (`InterA&InterB`) | `deep_immutability.php:194` | `-` | `-` | `unknown(intersection:InterA&InterB)` |
| `$closureProp` (`\Closure`) | `deep_immutability.php:196` | `none` | `none` | `unknown(builtin:Closure)` |
| `$callableProp` (`callable(int): int`) | `deep_immutability.php:199` | `-` | `-` | `unknown(callable)` |

### Critical Findings for `functional.deepImmutability`

1. **`Type::hasInstanceProperty()` / `getInstanceProperty()` vs `Type::hasProperty()` / `getProperty()` across 2.1.18 and 2.4.0:**
   - Initial probe runs with `Type::hasInstanceProperty()` / `getInstanceProperty()` passed on PHPStan `2.4.0` but threw `Call to undefined method PHPStan\Type\Generic\GenericObjectType::hasInstanceProperty()` on PHPStan `2.1.18`.
   - Switching to `@api` `Type::hasProperty()` / `Type::getProperty()` passed identically on **both `2.1.18` and `2.4.0`** and passed `level: max` + `bleedingEdge` self-analysis with 0 errors. (On PHPStan 2.4.0, `Type::hasProperty()`/`getProperty()` carry `@deprecated` docblocks in favor of `hasInstanceProperty()`/`getInstanceProperty()`, which only matters if `phpstan-deprecation-rules` is enabled.)
2. **`Type::getProperty()` solves promoted generics; `ClassReflection::getNativeProperty()` does not:**
   - `ClassReflection::getNativeProperty()` resolved `@var T` on non-promoted `DeclaredBox::$value` (`DateTime`), but returned unresolved `T` / `U` on every promoted generic property (`Box`, `PrivateBox`, `Outer`, `Node`, `Wrap`).
   - `Type::getProperty($name, $scope)` resolved **all** of them — including `PrivateBox<DateTime>`'s private promoted property — to their concrete substituted types.
3. **Cycle-flag-aware memoization + depth cap:**
   - Keying `$visiting` and `$classCache` on `strtolower($class->getCacheKey())` (which includes resolved template arguments) terminates regular generic cycles (`Node<int>`) cleanly, prevents `DirtyA <-> DirtyB` visit-order cache poisoning via `dependsOnCycle`, and caps non-regular recursion (`Wrap<list<T>>`) deterministically.
4. **Boundary with P2's `functional.noMutablePropertyType`:**
   - P2's `TypeMutabilityClassifier` inspects single-level property types without generic substitution. To avoid duplicate diagnostics when both rules run (e.g., in an experimental preset), `functional.deepImmutability` should focus on class-level deep immutability contracts / generic-substituted object graphs and suppress overlapping direct-property reports already emitted by `noMutablePropertyType` (or define a non-overlapping contract boundary in Unit P3-3).

### Verdict: **Narrowed-Go**

- **Supported scope:** Recursive generic-aware deep immutability verification of object graphs with substituted template arguments (`Type::getProperty()`), cycle-safe memoization (`ClassReflection::getCacheKey()` + `dependsOnCycle`), configurable `maxDepth` cap returning `Unknown`, path-trace diagnostics, and strict `Unknown` reporting for intersections, `Closure`, `callable`, interfaces, abstract classes, and non-final classes.
- **Explicitly excluded:** Non-regular generic recursion deeper than `maxDepth` (reported as `Unknown`), uncatalogued built-in classes (`Unknown`), dynamic properties / Reflection mutations, and inherited private properties shadowed in parent classes (fallback to `getNativeProperty()` without generic substitution).

---

## Probe 3: `functional.hiddenMutation` & Live OSS Check (§6.4 Collector / Call Graph)

- **Probe Collector & Rule:** [`CallGraphProbeCollector.php`](../../packages/rules/tests/Probe/CallGraphProbeCollector.php), [`CallGraphProbeRule.php`](../../packages/rules/tests/Probe/CallGraphProbeRule.php) (`Rule<CollectedDataNode>`)
- **Fixtures:** [`Repo.php`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Repo.php), [`Leaf.php`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Leaf.php), [`Mid.php`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Mid.php), [`Top.php`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Top.php)
- **Test:** [`CallGraphProbeTest::testMultiFileCallGraph()`](../../packages/rules/tests/Probe/CallGraphProbeTest.php#L44-L64)

### Multi-File Collector & `CollectedDataNode` Results (Identical on 2.4.0 and 2.1.18)

| Case | Fixture Line | Observed Output |
|---|---|---|
| `CollectedDataNode::isOnlyFilesAnalysis()` | `Repo.php:1` (`CallGraphProbeRule.php:110`) | Exists and is `@api` on **both** 2.1.18 and 2.4.0 (`onlyFiles=no` in multi-file `RuleTestCase`) |
| 1-hop cross-file call to `#[Mutates]` (`Mid::step -> Leaf::mutate`) | `Mid.php:17` | `transitive_mutation Probe\CallGraph\Mid::step via Probe\CallGraph\Leaf::mutate` |
| Nested write (`$this->leaf->publicProp = 1`) | `Mid.php:22` | `nested_write Probe\CallGraph\Mid::nestedWrite` |
| 2-hop cross-file call (`Top::entry -> Mid::step -> Leaf::mutate`) | `Top.php:15` | `transitive_mutation Probe\CallGraph\Top::entry via Probe\CallGraph\Mid::step -> Probe\CallGraph\Leaf::mutate` |
| Mutual recursion (`Top::cycleA <-> Mid::cycleB`) | `Top.php:18-21`, `Mid.php:25-28` | Terminates cleanly; 0 false positives |
| Override adds `#[Mutates]` (`InMemoryRepo::save` vs `Repo::save`) | `Repo.php:20` | `override_adds_mutates Probe\CallGraph\InMemoryRepo::save overrides Probe\CallGraph\Repo::save` |
| Interface call without `#[Mutates]` on interface (`Top::viaInterface -> Repo::save`) | `Top.php:25` | `interface_call_unmarked Probe\CallGraph\Top::viaInterface -> Probe\CallGraph\Repo::save` |
| Dynamic method call `$this->{$method}()` & callable `$fn()` | `Top.php:30-31` | `dynamic_method` / `dynamic_callable` (opaque to static call-graph resolution) |

### Live Check of `dave-liddament/phpstan-effect-system` (`0.2.0`)

Full command transcripts, Composer rejections, and JSON outputs are in [docs/research/p3-effect-system-check.md](../research/p3-effect-system-check.md). Key findings:

1. **Constraint & packaging incompatibility:** `dave-liddament/phpstan-effect-system` `0.2.0` requires `php: ~8.4.0 || ~8.5.0` (rejected by Composer on PHP `8.3.37` and `8.6.0`, exit 2) and `phpstan/phpstan: ^2.2` (incompatible with our `^2.1.18` floor), and declares `extra.phpstan.includes: ["extension.neon"]` (auto-enabling via `extension-installer`, contrary to §7).
2. **Contract mismatch (`pure`/effects vs `mutation-free`):** On `PlainMutation` (`$this->count++`, `entry() -> helper() -> inc()`, `#[EffectFree('mutates')]`), `phpstan-effect-system` emitted **0 errors** because it does not inspect AST writes — it only propagates explicit `#[Effect('...')]` / `stubs` annotations to opt-in `#[EffectFree]` sinks. It also explicitly skips analysis when `$node->isOnlyFilesAnalysis()` is true (`AnnotatedMutation` returned 0 errors on single-file analysis vs 1 `effects.violation` on directory analysis).
3. **Coexistence:** On PHP 8.4/8.5 + PHPStan >= 2.2, `phpstan-effect-system` runs cleanly alongside `phpstan-functional/rules` with zero duplicate diagnostics (`functional.*` enforces `mutation-free` by default; `effects.*` enforces `pure`/I/O boundary rules).

### Verdict: **Narrowed-Go**

- **Supported scope:**
  - Direct nested writes rooted at `$this` (`$this->child->prop = ...`, `+=`, `++`, `unset`, destructuring) without `#[Mutates]` on the enclosing method/closure.
  - Cross-file 1-hop and multi-hop transitive propagation via `Collector` + `Rule<CollectedDataNode>` seeded by `#[Mutates]` methods and nested writes, with cycle termination and call-chain messages (`A -> B -> C`).
  - LSP override check flagging concrete overrides that add `#[Mutates]` when the parent/interface declaration lacks `#[Mutates]`.
  - Partial-analysis safety: skip cross-file propagation when `CollectedDataNode::isOnlyFilesAnalysis()` is true (still running local/1-hop checks safely).
  - Closures do not inherit `#[Mutates]` from enclosing methods, and diagnostics remain disjoint from `functional.explicitMutation` (direct `$this->prop`) and `functional.immutableParameter` (direct `$param` mutation).
- **Explicitly excluded:**
  - Dynamic calls (`$this->{$m}()`, `$fn()`, closures/callables without static target resolution), Reflection, magic `__call`/`__set`, `$alias = $this` aliasing, unannotated `vendor/` implementations of interfaces, cross-file propagation during single-file `isOnlyFilesAnalysis()` runs, and general `pure` / I/O effects (network, filesystem, time, randomness — documented separately from `mutation-free` per §6.4).

---

## PHPStan 2.1.18 vs 2.4.0 Comparison

| API / Behavior | PHPStan 2.1.18 | PHPStan 2.4.0 | Action / Impact |
|---|---|---|---|
| `Scope::hasVariableType()`, `isInFirstLevelStatement()`, `isInAnonymousFunction()` | Identical (63/63 probe entries match) | Identical | None |
| `Type::hasInstanceProperty()` / `Type::getInstanceProperty()` | **Absent** (`Error: Call to undefined method`) | Present (`@api`) | Do not call directly in code targeting `^2.1.18`; use `Type::hasProperty()` / `Type::getProperty()` instead. |
| `Type::hasProperty()` / `Type::getProperty()` | Present (`@api`), resolves promoted & declared generics | Present (`@api`, marked `@deprecated`), identical resolution | Use for `^2.1.18` compatibility (triggers 0 errors under `level: max` + `bleedingEdge` without `phpstan-deprecation-rules`). |
| `ClassReflection::getCacheKey()` & `getDisplayName()` | Identical (includes template args) | Identical | None |
| `CollectedDataNode` & `isOnlyFilesAnalysis(): bool` | Present (`@api`), verified in phar + Probe 3 | Present (`@api`), verified in phar + Probe 3 | Safe to rely on for `^2.1.18`. |
| `Expr\Assign` with `VirtualNode` RHS in `foreach ([...])` | Not emitted | Emitted (already guarded by `ExplicitMutationRule.php:44` and `ReassignmentScopeProbeRule.php:35`) | Guard required in any `Rule<Node>`/`Rule<Expr>` inspecting `Expr\Assign`. |

---

## 1-to-1 Claim -> Evidence Table

| Empirical Claim | Fixture / File Citation | Test Method |
|---|---|---|
| Straight-line first assign (`no`), second assign (`yes`), `+=`, `??=`, `++`/`--`, `[]=` / `['k']=`, `unset()`, and destructuring targets report expected `Scope::hasVariableType()` states | [`reassignment.php:12-29`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L12-L29) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| Mutually exclusive `if/else` init reports `has=no` in both branches; partial `if` then overwrite reports `has=maybe` | [`reassignment.php:31-50`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L31-L50) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| Mutually exclusive `try/catch` init reports `has=no` in both; pre-init or `try`-init overwritten in `catch` reports `has=yes` | [`reassignment.php:52-80`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L52-L80) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| Loop-local variables in `for`, `while`, `foreach` report `has=maybe` due to PHPStan loop widening, while `Foreach_` entry variables report `has=no` when fresh and `has=yes` when pre-initialized (`$outer`) | [`reassignment.php:86-115`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L86-L115) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| Inside `foreach`, pre-loop partial `$maybeBefore` and first write of `$twiceInLoop` both report `has=maybe`, while second write of `$twiceInLoop` reports `has=yes` | [`reassignment.php:120-135`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L120-L135) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| Parameter reassignment, closure fresh locals (`no`), closure `use ($captured)` (`yes`), uncaptured same-name variable (`no`), and arrow-function implicit capture (`yes`, `firstLevel=no`) all distinguish properly | [`reassignment.php:137-170`](../../packages/rules/tests/Fixtures/Probe/reassignment.php#L137-L170) | [`ReassignmentScopeProbeTest::testReassignmentScope`](../../packages/rules/tests/Probe/ReassignmentScopeProbeTest.php#L95-L106) |
| `Type::getProperty()` resolves promoted `@param T` (incl. `private`), `@var T`, nested `Outer<Box<T>>`, and `list<T>` generics on 2.1.18 and 2.4.0, whereas `ClassReflection::getNativeProperty()` returns unresolved `T`/`U` for promoted generics | [`deep_immutability.php:10-70`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L10-L70), [`152-185`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L152-L185) | [`DeepImmutabilityProbeTest::testGenericsCyclesAndUnknowns`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L55-L66) |
| Regular recursive generic `Node<int>` / `Node<DateTime>` terminates via cache-key cycle detection; non-regular `Wrap<int>` -> `Wrap<list<int>>` terminates deterministically at `MAX_DEPTH` | [`deep_immutability.php:72-97`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L72-L97), [`175-185`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L175-L185) | [`DeepImmutabilityProbeTest::testGenericsCyclesAndUnknowns`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L55-L66) |
| Mutual cycle `CleanA <-> CleanB` classifies `immutable`, and `DirtyA <-> DirtyB(DateTime)` classifies `mutable` in both forward (`DirtyA` first) and reverse (`DirtyB` first) entry orders without cache poisoning | [`deep_immutability.php:99-126`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L99-L126), [`187-191`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L187-L191), [`deep_immutability_reverse.php:10-16`](../../packages/rules/tests/Fixtures/Probe/deep_immutability_reverse.php#L10-L16) | [`DeepImmutabilityProbeTest::testGenericsCyclesAndUnknowns`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L55-L66), [`testMutualCycleReverseOrder`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L68-L79) |
| Intersection (`InterA&InterB`), `Closure`, and `callable` classify as `unknown` | [`deep_immutability.php:128-136`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L128-L136), [`193-199`](../../packages/rules/tests/Fixtures/Probe/deep_immutability.php#L193-L199) | [`DeepImmutabilityProbeTest::testGenericsCyclesAndUnknowns`](../../packages/rules/tests/Probe/DeepImmutabilityProbeTest.php#L55-L66) |
| Cross-file `Collector` + `CollectedDataNode` detects 1-hop (`Mid::step -> Leaf::mutate`), 2-hop (`Top::entry -> Mid::step -> Leaf::mutate`), nested `$this->leaf->publicProp = 1`, and terminates cleanly on mutual recursion (`Top::cycleA <-> Mid::cycleB`) | [`Leaf.php:10-28`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Leaf.php#L10-L28), [`Mid.php:15-28`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Mid.php#L15-L28), [`Top.php:13-21`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Top.php#L13-L21) | [`CallGraphProbeTest::testMultiFileCallGraph`](../../packages/rules/tests/Probe/CallGraphProbeTest.php#L44-L64) |
| Interface/override `#[Mutates]` mismatch (`InMemoryRepo::save` vs `Repo::save`), unmarked interface calls, dynamic calls (`$this->{$method}()`, `$fn()`), and `CollectedDataNode::isOnlyFilesAnalysis()` work on both 2.1.18 and 2.4.0 | [`Repo.php:10-25`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Repo.php#L10-L25), [`Top.php:23-32`](../../packages/rules/tests/Fixtures/Probe/CallGraph/Top.php#L23-L32), [`CallGraphProbeRule.php:27,110`](../../packages/rules/tests/Probe/CallGraphProbeRule.php#L27) | [`CallGraphProbeTest::testMultiFileCallGraph`](../../packages/rules/tests/Probe/CallGraphProbeTest.php#L44-L64) |
| `dave-liddament/phpstan-effect-system` `0.2.0` fails Composer constraints on PHP 8.3 & 8.6, requires `phpstan ^2.2`, auto-enables `extension.neon`, does not detect `$this->count++` without `#[Effect]`, and skips `isOnlyFilesAnalysis()` runs | [p3-effect-system-check.md](../research/p3-effect-system-check.md) | Live scratch Composer & `phpstan analyse` runs |

---

## Open Risks / Unverified

- **Warm PHPStan result cache with Collectors:** Probe 3 ran cold via `RuleTestCase`; single-file edits under a warm result cache with `CollectedDataNode` remain unverified (same open item noted in [p2-note.md](../p2-note.md)).
- **10k-line performance overhead:** Call-graph collection (`Collector<Node, ...>` inspecting every `MethodCall`/`NullsafeMethodCall`/`ClassMethod`) and deep generic graph traversal were not benchmarked on a 10k-line fixture yet (scheduled for Unit P3-5).
- **PHP version matrix for the new probes:** The full 108-test suite (including the new probes) was verified on PHP `8.4.28` across PHPStan `2.4.0` and `2.1.18`; PHP `8.3`, `8.5`, and `8.6` were not run for the new probe tests (PHP `8.3.37` and `8.6.0` were tested only for `phpstan-effect-system` Composer dry-runs).
- **Intermediate PHPStan versions:** Versions between `2.1.18` and `2.4.0` were not tested.
- **Real-world false-positive rate:** `noReassignment` on idiomatic PHP loops and `deepImmutability` `Unknown` rate on third-party libraries remain to be calibrated in Units P3-2..P3-5.

---

## Addendum (2026-12-07, P3-5)

- All three verdicts were implemented as Narrowed-Go (P3-2..P3-4) and are wired into the
  new `presets/experimental.neon` (= `strict.neon` + the three switches; nothing else
  differs). Design question 2 (duplicate diagnostics between `noMutablePropertyType` and
  `deepImmutability`) is answered: zero properties reported by both, integration-tested.
  Inside the preset, `deepImmutability` is largely shadowed because strict's
  `reportUnknownTypes: true` hands every Unknown and generic property to
  `noMutablePropertyType`; see [p3-note.md](../p3-note.md#interpretations-p3-5).
- **10k-line performance overhead** (open risk above): measured on the P1 fixture,
  experimental preset +11.1 % (parallel) / +8.6 % (single), within the ≤ 15 % target; the
  fixture does not exercise deep generic graphs or long call chains
  ([p3-note.md](../p3-note.md#performance-design-10)).
- **PHP version matrix** (open risk above): the full suite, including the P3 rules, ran on
  PHP 8.3–8.6 × PHPStan 2.4.0 and 2.1.18; results in
  [p3-note.md](../p3-note.md#verification-matrix).
- Still open: warm result cache with the noReassignment/deepImmutability paths (only
  hiddenMutation's was tested in P3-4), intermediate PHPStan versions, and the real-world
  false-positive and Unknown rates.
