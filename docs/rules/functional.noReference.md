# functional.noReference

Explicit PHP references are not allowed (design §5.4).

## What it detects

| Form | Example | Message |
|---|---|---|
| By-reference parameter in a function, method, closure or arrow function | `function f(array &$xs)`, `fn (int &$x) => $x`, `int &...$xs` | `Parameter &$xs of function f() is passed by reference.` |
| Return by reference | `function &f()`, `public function &items()`, `fn &() => $x`, `&get` hooks | `Function f() returns by reference.` |
| Reference assignment | `$a = &$b`, `$this->x = &$y` | `Reference assignment (=&) is not allowed.` |
| foreach by reference | `foreach ($xs as &$v)`, `foreach ($xs as $k => &$v)`, `foreach ($xs as [$a, &$b])` | `foreach by reference (&$value) is not allowed.` |
| Closure capture by reference | `function () use (&$x) {}` | `Closure captures $x by reference.` |
| By-reference array items / destructuring | `[&$x]`, `[&$a, $b] = $xs`, `list(, &$c) = $xs` | `By-reference array item (&$value) is not allowed.` |

The last row goes slightly beyond the §5.4 list. It is the same construct (`&` in source),
and leaving it out would leave an obvious loophole.

Ordinary object assignment (`$b = $a` for objects) is *not* a PHP reference and is not
reported (design §5.4).

## Configuration

`functional.rules.noReference` defaults to `false` in `config/services.neon` and is `true`
in `presets/recommended.neon`.

## Not analysed (MVP)

- **Calls to by-reference parameters:** `sort($xs)`, `preg_match($p, $s, $m)`,
  `array_push($xs, ...)`. Detecting them needs callee resolution and type information
  (Next). The absence of `&` in the calling code does **not** mean no reference is
  involved.
- **Signatures you do not own:** overriding a vendor method that requires `&$x` is still
  reported. Use a reasoned ignore.
- **Other declarations:** `global $x` and function-local `static $x` are not references in
  this rule's sense (Next: side-effect rules).
- **Traits:** trait methods are reported once per using class.
