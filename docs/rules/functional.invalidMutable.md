# functional.invalidMutable

Misuse of `#[Mutable]` / `#[Mutates]` (design §5.1).

## What it detects

| Case | Example | Message (shortened) |
|---|---|---|
| Missing reason | `#[Mutable] private int $a;` | `#[Mutable] on property X::$a requires a reason.` |
| Empty/whitespace reason (incl. Unicode spaces) | `#[Mutates(reason: '  ')]` | `... has an empty reason.` |
| Reason that does not resolve to one known string | `#[Mutable(reason: UNDEFINED)]`, `#[Mutable(reason: 42)]` | `... must have a reason that resolves to a known string.` |
| Contradiction with native readonly | `#[Mutable(...)] private readonly int $a;` | `#[Mutable] on property X::$a contradicts its readonly modifier.` |
| `#[Mutable]` in a `readonly class` | promoted or declared | `... contradicts its readonly class.` |
| Duplicate | two `#[Mutable]` on one property, two `#[Mutates]` on one method | `#[Mutable] is declared more than once on property X::$a.` |
| `#[Mutates]` on a property | | `#[Mutates] is not allowed on property X::$a; it marks methods.` |
| `#[Mutable]` on a method | | `#[Mutable] is not allowed on method X::m(); it marks properties.` |
| `#[Mutable]` on a non-promoted parameter (allowed since v0.2, §6.2): missing, blank or unresolvable reason; duplicates | `function f(#[Mutable] Order $o)` | `#[Mutable] on parameter $o of method X::f() requires a reason.` |
| `#[Mutates]` on a parameter | `function f(#[Mutates(reason: '...')] Order $o)` | `#[Mutates] is not allowed on parameter $o of method X::f(); it marks methods.` |

Promoted constructor parameters are properties. `#[Mutable]` is allowed on them, and they
are checked like declared properties.

`#[Mutable]` on a parameter (functions, methods, closures, arrow functions, property
hooks) is the exemption of [`functional.immutableParameter`](functional.immutableParameter.md).
It targets `Attribute::TARGET_PARAMETER` since v0.2; it is **not** reported as a wrong
target any more (v0.1 reported every `#[Mutable]` on a parameter). Reasons are validated
with the same rule as on properties (see below). Closure parameters are read from the AST,
because PHPStan reflection exposes no attributes for them.

Attribute names are resolved: `use ... as Alias` and fully qualified names count, and a
foreign `Other\Mutable` is not ours.

## Reason values: decision

The design asks for a non-empty string literal "in principle" and leaves constants open.
**Decision:** the reason must resolve, in PHPStan's type for the attribute argument, to
**exactly one non-blank constant string**.

- **Accepted:**
  - a literal `'...'`;
  - literal concatenation `'a' . 'b'`;
  - a class constant `self::REASON`;
  - a global constant whose value PHPStan knows.

  PHP only allows constant expressions in attribute arguments, so these values are
  statically known, and a shared reason constant is a legitimate pattern.
- **Reported:**
  - a constant PHPStan cannot resolve (undefined, or declared in code PHPStan does not
    see);
  - a non-string value;
  - a constant that resolves to `''` or only whitespace.

`functional.explicitMutation` uses the same check: a `#[Mutates]` with an invalid reason
does not authorise writes.

## Overlap with PHPStan core (documented, intentional)

PHPStan core (level 0) already reports some of these cases through the attribute classes'
`#[Attribute]` flags and constructor:

| Case | Core identifier |
|---|---|
| Missing reason | `arguments.count` |
| Duplicates | `attribute.nonRepeatable` |
| Wrong targets | `attribute.target` |

This rule reports them as well, for three reasons:

1. The task and the design require them under one stable identifier, so they can be
   baselined and ignored consistently.
2. The design's allowed targets ("MVP") may differ from the PHP attribute flags later
   (for example parameter targets in design §6.2).
3. The message explains the contract.

Core does **not** report blank or unresolvable reasons, or readonly contradictions.
To keep a single diagnostic per defect, ignore one of the two identifiers for your paths.

## Configuration

`functional.rules.invalidMutable` defaults to `false` in `config/services.neon` and is
`true` in `presets/recommended.neon`.

## Not analysed

- **Static properties:** skipped. `#[Mutable]` there has no effect and
  `functional.mutableStaticState` already reports the declaration.
- **Attributes elsewhere:** on classes, class constants, enum cases and functions. PHPStan core reports wrong targets there (`attribute.target`).
- **Pointless `#[Mutates]`:** on a method that never writes, on a constructor, or on a static
  method. Not reported.
- **`#[Mutates]` on interfaces/abstract methods:** allowed, but it does **not** carry over to
  implementations. Each implementing method needs its own.
- **PHPDoc `@readonly` + `#[Mutable]`:** not reported as a contradiction; only native readonly
  is.
- **Traits:** members are checked once per using class.
