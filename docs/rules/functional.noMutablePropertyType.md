# functional.noMutablePropertyType

Properties must not hold a known mutable object type (design §6.1). `readonly DateTime $at`
does not stop `$this->at->modify(...)`, so native `readonly` does **not** exempt a property.

Opt-in: **off** in `presets/recommended.neon`, **on** in `presets/strict.neon`.

## What it detects

Declared and promoted instance properties. The readable type is used, so PHPDoc types
(`@var list<DateTime>`) count. The type is classified with PHPStan's Type API (no string
comparison of type names).

| Type | Outcome |
|---|---|
| `DateTime` and subclasses (`class MyDate extends DateTime`) | **Mutable**, reported |
| `ArrayObject`, `ArrayIterator`, `SplDoublyLinkedList` (`SplStack`, `SplQueue`), `SplHeap`, `SplPriorityQueue`, `SplFixedArray`, `SplObjectStorage`, `WeakMap`, `DateInterval`, `stdClass` | **Mutable**, reported |
| Union / nullable | every branch is classified: one mutable branch makes the property mutable (`int\|DateTime`, `?DateTime`) |
| `array`, `list<T>`, `array<K, T>`, array shapes | the element types are classified (`array{at: DateTime, n: int}`, `list<DateTime>`) |
| scalars, `null`, enums, `DateTimeImmutable`, `DateTimeZone` | immutable |
| a class with evidence of immutability (below) | immutable |
| a class that declares a `#[Mutable]` property | **Mutable** |
| a `readonly class`/final-readonly class holding a mutable type (`readonly class Event { DateTime $at }`) | **Mutable** "via `Event::$at`" |
| `mixed`, `object`, `iterable`, interfaces, abstract classes, non-final classes, intersections, built-in classes not listed above, unknown classes | **Unknown** |

Example message:
`Property Holder::$at of type DateTime holds mutable state: DateTime is a known mutable type.`

### Evidence rule: when a class counts as immutable

A user class is immutable only with evidence, never by default:

1. it is not an interface, abstract class or trait;
2. it declares no `#[Mutable]` instance property (own or inherited);
3. it is a native `readonly class`, **or** it is `final`, does not allow dynamic properties
   and **every** instance property in its hierarchy is native `readonly`;
4. and every property type classifies as immutable (this is the single structural level:
   the class's own properties, whose types go through the same classifier).

Built-in classes qualify only as native readonly classes: they keep state outside declared
properties (`Generator`, `SplObjectStorage`), so "no mutable declared property" proves
nothing for them. Cycles (`final readonly class Node { ?Node $next }`) are assumed immutable
while the class is being classified; results are cached per class.

Limits: generic arguments of objects (`Collection<DateTime>`) are not inspected; template
types are classified by their bound; PHPDoc `@readonly`/`@immutable` is not evidence;
classes with property hooks fail the evidence rule; the *behaviour* of methods is never
analysed (a `final readonly` class can still call a mutable service).

### Unknown types: fail-open vs strict

- **Default / recommended:** unknown is **not** reported (fail-open). The rule never
  flags what it cannot classify.
- **`functional.reportUnknownTypes: true`** (set by `presets/strict.neon`): unknown is
  reported as
  `Property X::$y of type T cannot be shown to be immutable: <reason>.`

## Exemptions

- `#[Mutable(reason: '...')]` on the property (including a promoted constructor parameter)
  declares that holding mutable state is intentional.
- Static properties (see `functional.mutableStaticState`) and virtual hooked properties
  (no backing storage).

## Configuration

```neon
parameters:
    functional:
        mutableTypes:               # added to the built-in denylist (FQCN; subclasses/implementations count)
            - 'App\Infrastructure\Registry'
        immutableTypes:             # wins over every other classification, even the denylist
            - 'App\Clock\FrozenClock'
        reportUnknownTypes: false   # true in presets/strict.neon
        rules:
            noMutablePropertyType: false   # true in presets/strict.neon
```

Class names use single backslashes (NEON single quotes do not escape); doubled and
leading backslashes are tolerated, an empty entry is a configuration error.

## Not analysed

- Method bodies and where a value comes from: only the declared property type is checked.
  A property typed `Money` is not checked for what `Money` does internally beyond the
  evidence rule.
- Generic type arguments of objects, and template parameters beyond their bound (the
  experimental `functional.deepImmutability` substitutes them; see its page for how the
  two rules split findings).
- Types that are unknown by default (see above), unless `reportUnknownTypes` is on.
- Local variables, parameters and return types.
- Traits: trait properties are reported once per using class.
