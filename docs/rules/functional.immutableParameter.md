# functional.immutableParameter

Parameters are read-only by default (design §6.2): a function must not modify an object it
receives unless the parameter is marked `#[Mutable(reason: '...')]`.

Opt-in: **off** in `presets/recommended.neon`, **on** in `presets/strict.neon`.

```php
function calculate(Order $order): int
{
    $order->status = 'x';   // reported: write to a parameter
    $order->touch();        // reported when touch() carries #[Mutates]
    return $order->total();
}

function cancel(#[Mutable(reason: 'Command explicitly updates its argument')] Order $order): void
{
    $order->cancel();       // ok: the parameter is declared mutable
}
```

## What it detects

In in-scope functions, methods, closures, arrow functions and property hooks:

| Form | Example | Message (shortened) |
|---|---|---|
| Direct write rooted at the parameter, through an object | `$p->x = 1`, `$p->x += 1`, `$p->n++`, `$p->items[] = 1`, `$p->a->b = 1`, `$p['k'] = 1` (ArrayAccess object), `[$p->a, $p->b] = $xs`, `foreach ($xs as $p->x)` | `Write to $order->status modifies parameter $order of calculate(), which is read-only.` |
| `unset` | `unset($p->x)`, `unset($p->tags['k'])` | `unset($order->tags[...]) modifies parameter ...` |
| Call to a `#[Mutates]` method on the parameter | `$p->touch()`, `$p?->touch()`, `$p->child->touch()` | `Call to #[Mutates] method Order::touch() modifies parameter $order of ..., which is read-only.` |
| Passing the parameter (or a path) to a by-reference parameter | `sort($p)`, `array_push($p->tags, 1)`, `preg_match($re, $s, $p)` | `Passing $items by reference to parameter &$array of sort() modifies parameter $items of ...` |
| Passing a read-only parameter to a callee's `#[Mutable]` parameter (contract violation) | `cancelOrder($p)` where `cancelOrder(#[Mutable(...)] Order $o)` | `Passing $order to #[Mutable] parameter $order of cancelOrder() modifies parameter ...` |

### How calls are resolved

Callees are resolved with PHPStan reflection: named functions, methods (through the
receiver's type), static methods and constructors (`new`). `#[Mutates]` is looked up on the
method in the receiver's whole hierarchy (class, parents, interfaces, traits); for a union
receiver one branch with `#[Mutates]` is enough. By-reference information comes from
PHPStan's function map and signatures, so it works for built-in functions. `#[Mutable]` on
callee parameters is read only for callees with one signature variant (all user code).

### Closures

- A closure/arrow-function parameter is read-only unless that parameter is `#[Mutable]`.
- Closures **do not inherit** permissions: a `#[Mutable]` parameter of the enclosing
  function is still read-only when modified inside a closure that captures it
  (`closures do not inherit #[Mutable]`).
- A variable shadowed by a closure parameter, or not captured by a `function () use ()`
  closure, is a local variable and not reported.
- Closure parameters are handled with two Collectors plus a `CollectedDataNode` rule
  (the public reflection API exposes no attributes for closure parameters). The
  diagnostics therefore come from the end-of-run collected-data phase; `ignoreErrors` and
  baselines match them by identifier/path as usual. Collectors only run when the rule is
  enabled. Their behaviour with a *warm result cache* across changed files was not
  separately verified.

## Exemption: `#[Mutable]` on the parameter

`#[Mutable(reason: '...')]` now targets parameters (`Attribute::TARGET_PARAMETER` in
`phpstan-functional/attributes`). `functional.invalidMutable` validates the reason there like
for properties. On a promoted constructor parameter it applies to both the property and the
parameter. `#[Mutates]` is not allowed on parameters.

## Configuration

```neon
parameters:
    functional:
        rules:
            immutableParameter: false   # true in presets/strict.neon
```

## Not analysed

- **Name-based tracking:** a parameter that is reassigned (`$order = clone $order;`) is
  still treated as the parameter, so later writes to the clone are reported. Use a
  differently named local variable.
- **Writes to the function's own copy** are not mutations: `$p = 1`, `$arrayParam[] = 1`
  (arrays are values). Writes to an array *inside an object* are.
- **Unknown/dynamic calls:** `$p->$name()`, `$p->{$expr}()`, `$f($p)`, calls on `mixed`,
  methods that do not exist, first-class callables, arguments after `...$unpack` are not
  analysed.
- **Methods without `#[Mutates]`** are assumed read-only (no inference from method bodies;
  indirect mutation is design §6.4 / Research).
- **Aliases:** `$alias = $p; $alias->x = 1;` and values reached through other variables.
- **By-reference passing of a non-parameter root** is not this rule's business.
- Static properties and globals; objects obtained from a parameter by method call
  (`$p->getChild()->x = 1`).
- Interface/abstract/union dispatch beyond "any hierarchy member or union branch with
  `#[Mutates]`" (implementations that are not visible are unknown).
- Traits: trait methods are reported once per using class.
