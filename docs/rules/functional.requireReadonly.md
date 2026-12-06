# functional.requireReadonly

Instance properties must be readonly or explicitly marked `#[Mutable]` (design §5.1).
With the recommended preset, a `#[Mutable]` property must also be `private`.

## What it detects

```php
final class Counter
{
    private int $count = 0;              // error: must be readonly or #[Mutable]

    #[Mutable(reason: 'Accumulator')]
    public int $total = 0;               // error (recommended preset): must be private
}
```

Messages:

- `Property App\Domain\Counter::$count must be readonly or explicitly marked #[Mutable].`
- `Property App\Domain\Counter::$total is #[Mutable] and public; mutable properties must be private.`

A property is accepted as readonly if any of these holds:

- it is native `readonly`;
- its class is `readonly`;
- it has PHPDoc `@readonly`, or its class has `@immutable`, in both cases **without**
  `@phpstan-allow-private-mutation`.

Declared and promoted properties are covered. Each property is reported exactly once.

## Configuration

| Key | Default (`config/services.neon`) | `presets/recommended.neon` |
|---|---|---|
| `functional.rules.requireReadonly` | `false` | `true` |
| `functional.mutableMustBePrivate` | `false` | `true` |

`mutableMustBePrivate` uses the property's *read* visibility, so `public private(set)` and
`protected` are reported too. Rationale: public or protected mutable storage can be written
from outside or by subclasses, and this package does not analyse those writes.

## Not analysed / by design

- **Static properties:** skipped here; `functional.mutableStaticState` reports them.
- **PHP 8.4 hooks:**
  - virtual hooked properties (no backing store) are not reported;
  - backed hooked properties cannot be `readonly` in PHP, so `#[Mutable]` is the only fix.
- **Traits:** a trait property is analysed once per using class, so one trait property gives
  one diagnostic per using class ("in context of class X"). This is intentional: the
  result depends on the using class (for example a `readonly` class).
- **Not checked here:**
  - whether `#[Mutable]` itself is valid (reason, contradictions): see
    [functional.invalidMutable](functional.invalidMutable.md);
  - whether writes are allowed: see [functional.explicitMutation](functional.explicitMutation.md).
- **Deep immutability:** a `readonly DateTime` property still holds a mutable object
  (design §6.1, Next).
