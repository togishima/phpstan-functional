# functional.noSetter

Public and protected setters are not allowed (design §5.3). This is a name-based design
rule.

## What it detects

- **Setter names:** public or protected methods (including static and abstract methods, and
  interface methods) whose name is `set` + an uppercase letter.
  - PHP method names are case-insensitive, so the `set` prefix is compared
    case-insensitively: `setName`, `SetName` and `SETName` all match.
  - The fourth character must be an uppercase `A-Z` (the camelCase word boundary). So
    `setup`, `settings`, `set`, `reset` and `set_name` do **not** match.
- **`__set`:** always reported, in any case and with any visibility. It makes every
  undeclared property writable.

Messages:

- `Method App\Domain\Customer::setName() is a setter; public and protected setters are not allowed.`
- `Magic method App\Domain\Customer::__set() makes arbitrary properties writable and is not allowed.`

Errors are reported on the method's first line. If the method has attributes, that is the
attribute line.

## Configuration

`functional.rules.noSetter` defaults to `false` in `config/services.neon` and is `true` in
`presets/recommended.neon`.

## By design / not analysed

- **Private methods** are exempt (helpers).
- **`#[Mutates]` does not exempt a setter.**
- **External contracts:** implementing an interface you do not own (e.g. `setLogger()`) is
  still reported. Use a reasoned `ignoreErrors` entry or exclude the path.
- **No name, no report:** `changeName()` with the same body as a setter is not reported by
  this rule. Detecting state changes is
  [functional.explicitMutation](functional.explicitMutation.md)'s job.
- **Not matched:** snake_case `set_name` and all-lowercase `setname`. The heuristic needs the
  camelCase boundary.
- **Not forbidden:** legitimate state transitions such as `cancel()`, `approve()` and
  `increment()`.
- **Traits:** a setter in a trait is reported once per using class.
