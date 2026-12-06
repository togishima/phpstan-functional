# functional.mutableStaticState

Static properties are shared mutable state and are not allowed (design §5.5).

## What it detects

Every static property declaration:

- any visibility (`public`, `protected`, `private`);
- several static properties in one statement (one diagnostic each);
- in final, abstract and anonymous classes and in traits.

PHP has no `readonly` static properties, so every static property is writable.

Message:
`Static property App\Domain\Registry::$instance is shared mutable state; static properties are not allowed.`

Class constants (`const`, including typed and array constants) are fine.

## Configuration

`functional.rules.mutableStaticState` defaults to `false` in `config/services.neon` and is
`true` in `presets/recommended.neon`.

## By design / not analysed

- **No `#[Mutable]` exemption** in the MVP (design §5.5). Disable the rule or use a reasoned
  ignore.
- **Promoted constructor parameters** cannot be static (PHP), so there is nothing to check
  there.
- **Not analysed:**
  - function-local `static $x`;
  - `global $x`;
  - superglobal writes.

  These are Next candidates for side-effect rules. This rule does not guarantee the absence
  of global state.
- **Static property writes** (`self::$x = 1`) are not reported separately: the declaration
  is the error.
- **Traits:** a static property in a trait is reported once per using class.
