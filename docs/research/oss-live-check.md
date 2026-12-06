# Empirical OSS Coexistence Check (Design §14)

- **Date:** 2026-12-06
- **Environment:** PHP 8.4.28, Composer 2.11.3, PHPStan 2.4.0
- **Purpose:** Satisfy [docs/design.md](../design.md) §14 ("install via Composer and run against a minimal fixture, rather than trusting README descriptions alone") and close Blocker #1 from [codex-review-p0.md](codex-review-p0.md).

## 1. Scratch Project Setup & Installed Versions

A temporary Composer project was created outside `packages/` (`scratch-oss-check/`, deleted after evidence capture) consuming local `path` repositories for `phpstan-functional/attributes` and `phpstan-functional/rules` alongside Packagist releases of all three candidate rule packages (without `phpstan/extension-installer`, so each package's `.neon` or services could be tested both standalone and combined):

```json
{
    "name": "phpstan-functional/scratch-oss-check",
    "type": "project",
    "require": {
        "php": "^8.4",
        "phpstan-functional/attributes": "@dev"
    },
    "require-dev": {
        "phpstan/phpstan": "2.4.0",
        "phpstan-functional/rules": "@dev",
        "shipmonk/phpstan-rules": "*",
        "phpstan/phpstan-strict-rules": "*",
        "phauthentic/phpstan-rules": "*"
    }
}
```

Commands executed:

```bash
php8.4 ~/.local/bin/composer install --no-interaction
php8.4 ~/.local/bin/composer show --direct
```

Installed direct packages (`composer show --direct`):

```text
phauthentic/phpstan-rules     1.10.0
phpstan-functional/attributes dev-main a5444d2 Runtime attributes (#[Mutabl...
phpstan-functional/rules      dev-main 13c2feb PHPStan rules for pragmatic ...
phpstan/phpstan               2.4.0            PHPStan - PHP Static Analysi...
phpstan/phpstan-strict-rules  2.1.3            Extra strict and opinionated...
shipmonk/phpstan-rules        4.4.1            Various extra strict PHPStan...
```

All three Packagist packages resolved and installed cleanly on PHP 8.4.28 and PHPStan 2.4.0.

## 2. Minimal Fixture

`src/Sample.php` containing a mutable static property (line 9), a non-readonly public property (line 11), and a setter (line 18, mutating `$this->name` on line 20):

```php
<?php

declare(strict_types=1);

namespace OssCheck;

final class Sample
{
    public static int $counter = 0;

    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }
}
```

## 3. Standalone Results per Package (`level: 8`, `paths: [src]`)

Command template:

```bash
php8.4 vendor/bin/phpstan analyse --no-progress --error-format=json --configuration=<config>
```

| Package | Config included | Exit | Diagnostics on `Sample.php` |
|---|---|---:|---|
| `phpstan-functional/rules` (`dev-main`) | `vendor/phpstan-functional/rules/presets/recommended.neon` | 1 | Line 9 `functional.mutableStaticState`, Line 11 `functional.requireReadonly`, Line 18 `functional.noSetter`, Line 20 `functional.explicitMutation` |
| `shipmonk/phpstan-rules` (`4.4.1`) | `vendor/shipmonk/phpstan-rules/rules.neon` | 1 | Line 11 `shipmonk.publicPropertyNotReadonly` (does not report static property or setter) |
| `phpstan/phpstan-strict-rules` (`2.1.3`) | `vendor/phpstan/phpstan-strict-rules/rules.neon` | 0 | None (0 errors; does not report non-readonly public property, setter, or static property) |
| `phauthentic/phpstan-rules` (`1.10.0`) | Manual `services:` for `ClassMustBeReadonlyRule` + `ForbiddenAccessorsRule` matching `/^OssCheck\\/` | 1 | Line 7 `phauthentic.architecture.classMustBeReadonly`, Line 18 `phauthentic.architecture.forbiddenAccessors` (does not report static property) |

### Verbatim standalone output excerpts

**`phpstan-functional/rules`:**

```json
{"totals":{"errors":0,"file_errors":4},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":4,"messages":[{"message":"Static property OssCheck\\Sample::$counter is shared mutable state; static properties are not allowed.","line":9,"ignorable":true,"tip":"Use a class constant for fixed values, or pass the state explicitly as an object.","identifier":"functional.mutableStaticState"},{"message":"Property OssCheck\\Sample::$name must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Method OssCheck\\Sample::setName() is a setter; public and protected setters are not allowed.","line":18,"ignorable":true,"tip":"Return a modified copy (e.g. withName()) or name the state transition after its intent.","identifier":"functional.noSetter"},{"message":"Mutation of $this->name requires #[Mutates] on OssCheck\\Sample::setName().","line":20,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

**`shipmonk/phpstan-rules` (`4.4.1`):**

```json
{"totals":{"errors":0,"file_errors":1},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":1,"messages":[{"message":"Public property `name` not marked as readonly.","line":11,"ignorable":true,"identifier":"shipmonk.publicPropertyNotReadonly"}]}},"errors":[]}
```

**`phpstan/phpstan-strict-rules` (`2.1.3`):**

```json
{"totals":{"errors":0,"file_errors":0},"files":{},"errors":[]}
```

**`phauthentic/phpstan-rules` (`1.10.0`):**

```json
{"totals":{"errors":0,"file_errors":2},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":2,"messages":[{"message":"Class OssCheck\\Sample must be readonly.","line":7,"ignorable":true,"identifier":"phauthentic.architecture.classMustBeReadonly"},{"message":"Class OssCheck\\Sample must not have a public setter method setName().","line":18,"ignorable":true,"identifier":"phauthentic.architecture.forbiddenAccessors"}]}},"errors":[]}
```

## 4. Combined Runs Alongside `phpstan-functional/rules`

### 4.1 `phpstan-functional` + `shipmonk/phpstan-rules` (default settings)

**Duplicate confirmed on line 11 (`public string $name`):** both `functional.requireReadonly` and `shipmonk.publicPropertyNotReadonly` fire for the same property declaration (5 total errors).

```json
{"totals":{"errors":0,"file_errors":5},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":5,"messages":[{"message":"Static property OssCheck\\Sample::$counter is shared mutable state; static properties are not allowed.","line":9,"ignorable":true,"tip":"Use a class constant for fixed values, or pass the state explicitly as an object.","identifier":"functional.mutableStaticState"},{"message":"Property OssCheck\\Sample::$name must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Public property `name` not marked as readonly.","line":11,"ignorable":true,"identifier":"shipmonk.publicPropertyNotReadonly"},{"message":"Method OssCheck\\Sample::setName() is a setter; public and protected setters are not allowed.","line":18,"ignorable":true,"tip":"Return a modified copy (e.g. withName()) or name the state transition after its intent.","identifier":"functional.noSetter"},{"message":"Mutation of $this->name requires #[Mutates] on OssCheck\\Sample::setName().","line":20,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

### 4.2 Disabling `shipmonkRules.enforceReadonlyPublicProperty`

Verified against `vendor/shipmonk/phpstan-rules/rules.neon`: `shipmonkRules.enforceReadonlyPublicProperty.enabled` is a global boolean parameter (default `%shipmonkRules.enableAllRules%`, which is `true`). ShipMonk does **not** have a per-namespace switch for it.

Config tested:

```neon
includes:
    - vendor/phpstan-functional/rules/presets/recommended.neon
    - vendor/shipmonk/phpstan-rules/rules.neon

parameters:
    level: 8
    paths:
        - src
    shipmonkRules:
        enforceReadonlyPublicProperty:
            enabled: false
```

Output excerpt (4 errors; `shipmonk.publicPropertyNotReadonly` is suppressed, while all 4 `functional.*` diagnostics remain):

```json
{"totals":{"errors":0,"file_errors":4},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":4,"messages":[{"message":"Static property OssCheck\\Sample::$counter is shared mutable state; static properties are not allowed.","line":9,"ignorable":true,"tip":"Use a class constant for fixed values, or pass the state explicitly as an object.","identifier":"functional.mutableStaticState"},{"message":"Property OssCheck\\Sample::$name must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Method OssCheck\\Sample::setName() is a setter; public and protected setters are not allowed.","line":18,"ignorable":true,"tip":"Return a modified copy (e.g. withName()) or name the state transition after its intent.","identifier":"functional.noSetter"},{"message":"Mutation of $this->name requires #[Mutates] on OssCheck\\Sample::setName().","line":20,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

Note for documentation: `shipmonkRules.enforceReadonlyPublicProperty.enabled: false` disables the rule globally (all other ShipMonk rules stay enabled). Users who want to keep ShipMonk's check active outside `phpstan-functional`'s scope can instead suppress `identifier: shipmonk.publicPropertyNotReadonly` per `path` in `ignoreErrors`.

### 4.3 `phpstan-functional` + `phpstan/phpstan-strict-rules`

**No duplicate diagnostics** on the fixture (4 errors, identical to `phpstan-functional` alone).

```json
{"totals":{"errors":0,"file_errors":4},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":4,"messages":[{"message":"Static property OssCheck\\Sample::$counter is shared mutable state; static properties are not allowed.","line":9,"ignorable":true,"tip":"Use a class constant for fixed values, or pass the state explicitly as an object.","identifier":"functional.mutableStaticState"},{"message":"Property OssCheck\\Sample::$name must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Method OssCheck\\Sample::setName() is a setter; public and protected setters are not allowed.","line":18,"ignorable":true,"tip":"Return a modified copy (e.g. withName()) or name the state transition after its intent.","identifier":"functional.noSetter"},{"message":"Mutation of $this->name requires #[Mutates] on OssCheck\\Sample::setName().","line":20,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

### 4.4 `phpstan-functional` + `phauthentic/phpstan-rules`

When both are enabled on the same namespace (`/^OssCheck\\/`), **6 errors** are emitted with overlapping diagnostics:

- **Duplicate on line 18 (`setName()`):** both `phauthentic.architecture.forbiddenAccessors` and `functional.noSetter` fire for the setter.
- **Overlapping readonly complaint (line 7 vs line 11):** `phauthentic.architecture.classMustBeReadonly` flags the class while `functional.requireReadonly` flags the non-readonly property.

```json
{"totals":{"errors":0,"file_errors":6},"files":{"/home/hatch/workspace/phpstan-functional/scratch-oss-check/src/Sample.php":{"errors":6,"messages":[{"message":"Class OssCheck\\Sample must be readonly.","line":7,"ignorable":true,"identifier":"phauthentic.architecture.classMustBeReadonly"},{"message":"Static property OssCheck\\Sample::$counter is shared mutable state; static properties are not allowed.","line":9,"ignorable":true,"tip":"Use a class constant for fixed values, or pass the state explicitly as an object.","identifier":"functional.mutableStaticState"},{"message":"Property OssCheck\\Sample::$name must be readonly or explicitly marked #[Mutable].","line":11,"ignorable":true,"tip":"Make the property readonly, or add #[\\PhpstanFunctional\\Attribute\\Mutable(reason: '...')] if mutation is intentional.","identifier":"functional.requireReadonly"},{"message":"Class OssCheck\\Sample must not have a public setter method setName().","line":18,"ignorable":true,"identifier":"phauthentic.architecture.forbiddenAccessors"},{"message":"Method OssCheck\\Sample::setName() is a setter; public and protected setters are not allowed.","line":18,"ignorable":true,"tip":"Return a modified copy (e.g. withName()) or name the state transition after its intent.","identifier":"functional.noSetter"},{"message":"Mutation of $this->name requires #[Mutates] on OssCheck\\Sample::setName().","line":20,"ignorable":true,"tip":"Return a new instance instead, or mark the method #[\\PhpstanFunctional\\Attribute\\Mutates(reason: '...')] and the property #[Mutable].","identifier":"functional.explicitMutation"}]}},"errors":[]}
```

## 5. Conclusions

- Confirmed empirically that none of the three candidate packages covers static property bans, `#[Mutable]`/`#[Mutates]` contract validation, or general `$this->prop` mutation tracking; `phpstan-strict-rules` emitted 0 diagnostics on all three constructs.
- Confirmed the README's overlap claims for `shipmonk.publicPropertyNotReadonly` and Phauthentic `classMustBeReadonly` / `forbiddenAccessors`, and verified that `shipmonkRules.enforceReadonlyPublicProperty.enabled: false` removes the ShipMonk duplicate (globally, as ShipMonk exposes a boolean toggle rather than per-namespace scoping).
- Note: narrow edge-case overlaps (`shipmonk.unsettingClassProperty` on `unset($this->prop)` and `strict-rules` `property.dynamicName` on `$this->{$name}`) were inspected in [existing-oss.md](existing-oss.md) and were not separately exercised in `Sample.php`.
