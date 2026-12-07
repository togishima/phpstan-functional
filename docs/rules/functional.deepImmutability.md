# functional.deepImmutability (experimental)

A class that claims immutability must be immutable through its **whole object graph**,
including generic type arguments (design §6.1, ADR 0002 "Narrowed-Go").
`readonly class Order { Box<DateTime> $box }` is shallowly readonly, but
`$order->box->value->modify('+1 day')` changes it.

**Experimental: off by default and in `recommended.neon` / `strict.neon`**; enabled by
`presets/experimental.neon`, or with `functional.rules.deepImmutability: true`.

> **Under `presets/experimental.neon` this rule is mostly silent.** That preset includes
> `strict.neon`, which turns on `noMutablePropertyType` with `reportUnknownTypes: true`.
> Every property that rule reports (including every generic property like `Box<DateTime>`,
> whose `T` it sees as Unknown) is skipped here, see the
> [boundary](#boundary-with-functionalnomutablepropertytype). On this rule's own fixtures
> the experimental preset adds **no** `deepImmutability` finding; with
> `reportUnknownTypes: false` on top of the preset it adds 22 (the generic traces and the
> deep paths). Set `reportUnknownTypes: false` to get this rule's output.

## Which classes are checked

Classes that claim immutability structurally:

- a native `readonly class`, or
- a `final` class (not allowing dynamic properties) whose instance properties are all
  native `readonly`.

Every declared or promoted instance property of such a class is analysed. Other classes
are not checked themselves (`functional.requireReadonly` covers non-readonly properties),
but they are classified when a checked class reaches them.

## What it reports

```
Property Order::$box breaks the deep immutability of Order: DateTime is a known mutable type (path: Order::$box -> Box<DateTime>::$value).
Property Order::$clock cannot be shown to be deeply immutable: Clock is an interface; its implementations are not known (path: Order::$clock).
```

The path lists every property hop, with the type arguments of each generic object.

The classification policy is that of `functional.noMutablePropertyType` (same denylist,
`functional.mutableTypes` / `functional.immutableTypes`, enums, and the evidence rule for
classes), applied recursively with these additions:

| Case | Outcome |
|---|---|
| `Box<DateTime>`, `Box<list<DateTime>>`, `Outer<Box<DateTime>>`, `list<Box<DateTime>>`, `Box<int>\|Box<DateTime>` | **Mutable**, with the path through the substituted generic properties |
| `Box<DateTimeImmutable>`, `Outer<Box<DateTimeImmutable>>` | immutable |
| `Order -> Line -> Product -> DateTime` (any depth) | **Mutable**; each class on the path whose claim is broken is reported at its own property |
| a class reached through the graph that declares a `#[Mutable]` property | **Mutable** |
| self-cycle `Node { ?Node $next }`, regular generic recursion `Node<T> { ?Node<T> $next }`, clean mutual cycle `A <-> B` | immutable |
| mutual cycle `A -> B(DateTime) -> A` | **Mutable**, whichever class is analysed first |
| interface, abstract class, non-final class, `Closure` and other built-ins, `mixed`, `object`, `callable`, intersections | **Unknown**, reported |
| non-regular recursion (`Wrap<T> { ?Wrap<list<T>> $next }`) | **Unknown** once more than `deepImmutabilityMaxDepth` classes are nested |

**Unknown is always reported** by this rule: an immutability claim that cannot be shown
is a finding. There is no fail-open switch; `functional.reportUnknownTypes` only affects
`noMutablePropertyType` (and the boundary below).

### Generic classes are parametric

The declaration of a generic class is checked with its own template types standing for
"any type, checked at each use": `final readonly class Box<T> { T $value }` is not
reported, every specialization (`Box<DateTime>` in another checked class) is. A template
whose bound is itself known mutable (`@template T of DateTime`) is mutable everywhere and
is reported at the declaration. A generic class used **without** type arguments (`Box`)
leaves `T` unresolved, which is Unknown.

### Cycles, memoization and the depth cap

- A class (with its type arguments, `ClassReflection::getCacheKey()`) that is already being
  analysed further up is assumed immutable (greatest fixpoint). A result is memoized only
  when every assumption it relied on was about the class itself, so a result computed
  under an unfinished assumption is never reused (no "cache poisoning" for
  `A -> B(DateTime) -> A`).
- The memo lives for one analysed property, so shared subgraphs (diamonds) are walked
  once per property and **results do not depend on the order in which PHPStan analyses
  files** (or on parallel workers).
- `functional.deepImmutabilityMaxDepth` (default 16, minimum 1) caps the number of nested
  classes. Past it the type is Unknown, with a shortened path. Capped results are never
  memoized, and a memoized result is reused only where the walk that produced it still
  fits under the cap: a class reached both within the cap and past it gives the same
  outcome whichever path is walked first, so **results do not depend on property
  declaration order**. Raise the cap if legitimate graphs are deeper.

## Boundary with functional.noMutablePropertyType

The two rules **never report the same property**:

- if `noMutablePropertyType` is enabled and would report the property (its shallow
  classification is Mutable, or Unknown while `reportUnknownTypes` is on), this rule
  skips it;
- otherwise this rule reports what its deep analysis finds.

So a direct `DateTime $at` belongs to `noMutablePropertyType` whenever that rule is on,
and to `deepImmutability` when it is off. Together the two rules report exactly the
properties each reports alone.

`noMutablePropertyType` does not substitute generics: it sees `Box<DateTime>::$value` as
its unbounded `T`, i.e. Unknown. With `reportUnknownTypes: true` (as in `strict.neon`) it
therefore reports `Box<DateTime>` as "cannot be shown to be immutable", and this rule stays
silent on that property. To get the generic trace while using both rules, set
`reportUnknownTypes: false`.

## Exemptions

- `#[Mutable(reason: '...')]` on the property (including a promoted parameter). A class
  with a `#[Mutable]` property is still Mutable when another checked class reaches it.
- Static properties (`functional.mutableStaticState`) and virtual hooked properties.
- Classes outside the configured namespaces / paths.
- Native `// @phpstan-ignore functional.deepImmutability`.

## Configuration

```neon
parameters:
    functional:
        mutableTypes: []             # shared with noMutablePropertyType
        immutableTypes: []           # shared; wins over every other classification
        deepImmutabilityMaxDepth: 16
        rules:
            deepImmutability: true   # off by default, on in presets/experimental.neon
```

## Not analysed

- Method bodies: a deeply immutable class can still call a mutable service, and values
  stored in a `readonly` property are not tracked to their origin.
- Properties inherited from a generic parent are checked at the parent's declaration
  (parametrically); a child's `@extends Box<DateTime>` specialization is not re-checked at
  the child, only when another checked class reaches the child.
- Private parent properties shadowed by a child property of the same name fall back to
  the parent's declared type without generic substitution.
- PHPDoc `@immutable` / `@readonly` is neither a claim nor evidence.
- Built-in classes beyond the documented lists, dynamic properties and Reflection writes.
- Non-regular recursion deeper than the cap (reported as Unknown, never as immutable).

## Implementation notes

`DeepImmutabilityAnalyzer` uses `@api` `Type::hasProperty()` / `Type::getProperty()` for
substitution. `Type::hasInstanceProperty()` / `getInstanceProperty()` are not used: they
do not exist on the PHPStan 2.1.18 floor (ADR 0002). On 2.4 the two used methods carry
`@deprecated`, which only matters with `phpstan-deprecation-rules`.
