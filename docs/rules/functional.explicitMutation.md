# functional.explicitMutation

Direct writes to `$this` state need explicit permission (design §5.2).

## What it detects

Every write whose root is `$this->property`:

| Form | Example |
|---|---|
| Assignment | `$this->count = 1` |
| Compound assignment | `+=`, `-=`, `*=`, `**=`, `%=`, `.=`, `<<=`, `\|=`, `??=`, ... |
| Increment/decrement | `++$this->count`, `$this->count--` |
| Array dimension (any depth) | `$this->items[] = $x`, `$this->items[0] = $x`, `$this->m['a']['b'][] = 1` |
| `unset` | `unset($this->items[0])`, `unset($this->prop)` |
| Destructuring (nested, keyed) | `[$this->x, $this->y] = $v`, `['a' => $this->x, 'b' => [$this->y]] = $v`, `list($this->x) = $v` |
| foreach targets | `foreach ($xs as $this->current)`, `foreach ($xs as $this->k => [$this->v])` |

Example message:
`Mutation of $this->count requires #[Mutates] on App\Domain\Counter::reset().`

## When a write is allowed

A write is allowed when any of these holds:

1. **Native readonly property** (incl. `readonly class`): never reported here. Readonly
   initialization rules, including re-initialization in `__clone`, belong to PHP and
   PHPStan core (`property.readOnlyAssignNotInConstructor` etc.), so they are not
   duplicated.
2. **Directly in the constructor body:** any write form. The number of assignments is
   left to core.
3. **Inside a property's own `set` hook,** writing that property's backing store (the
   assignment itself).
4. **Both declarations present:** the enclosing method has `#[Mutates]` with a valid
   reason (see [invalidMutable](functional.invalidMutable.md)) **and** the written
   property has `#[Mutable]`.
   - Missing `#[Mutates]` → `requires #[Mutates] on X::m()`.
   - Invalid reason → `requires #[Mutates] with a valid reason on X::m()`.
   - `#[Mutates]` present, property not `#[Mutable]` →
     `requires #[Mutable] on property X::$p (X::m() has #[Mutates])`.

     This rule reports the *write*. The property *declaration* is reported by
     requireReadonly/invalidMutable, so no node gets two of our diagnostics.

Always reported:

- **Writes inside closures and arrow functions,** even inside a `#[Mutates]` method or the
  constructor. PHPStan's Scope reports the enclosing method inside closures
  (ADR 0001 (d) 3), so the closure is detected explicitly and does not inherit the
  permission.
- **`__clone` and other special methods.** They are not exempted wholesale (design §5.2);
  use `#[Mutates]` + `#[Mutable]`.
- **Dynamic names** `$this->{$name}`. If `$name` resolves to one constant string, it is
  treated as that property. Otherwise the target is unknown, and the write is reported
  even in a `#[Mutates]` method (constructor excepted):
  `Mutation of dynamic property $this->{...} in X::m() has an unknown target and cannot be allowed by #[Mutates].`
- **Writes in `get` hooks,** and writes from a hook to *another* property.

Inherited properties (`#[Mutable] protected $x` in a parent) and trait members work.
Traits are analysed once per using class, so a write in a trait method gives one
diagnostic per using class.

## Configuration

`functional.rules.explicitMutation` defaults to `false` in `config/services.neon` and is
`true` in `presets/recommended.neon`.

## Not analysed (MVP)

| Case | Why / where |
|---|---|
| `$this->child->prop = 1`, `$this->items[0]->prop = 1` | Writes to a child object. The root property's `#[Mutable]` must not authorise it (design §5.2). Next/Research. |
| `$this->child->change()` | Method calls on children (Next/Research). |
| `$alias = $this; $alias->count++` | Needs alias analysis. |
| `sort($this->items)`, `preg_match(..., $this->m)` | Passing to by-reference parameters needs callee resolution (Next). |
| `$this->x = &$y` | Reported by [functional.noReference](functional.noReference.md), not here, so the node is not reported twice. |
| `self::$x = 1`, `static::$x++` | Static state: [functional.mutableStaticState](functional.mutableStaticState.md) forbids the declaration. |
| Writes to other objects (`$other->x = 1`) | Not `$this`. Parameter immutability is Next (design §6.2). |
| Closures bound with `Closure::bind()` outside a class | No class scope. |

## Coexistence

- shipmonk `shipmonk.unsettingClassProperty` overlaps for `unset($this->prop)`.
- strict-rules `property.dynamicName` overlaps for `$this->{$name}`.

Both overlaps are narrow; ignore one identifier if you run both packages.
