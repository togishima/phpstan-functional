# Existing PHPStan OSS Evaluation Report

- **Verification Date:** 2026-12-06
- **Design Doc Reference:** [docs/design.md](../design.md) (§4, §5, §8)
- **Target Project Baseline:** PHP 8.3+, PHPStan 2.x, MIT-compatible, explicit opt-in presets (`recommended.neon`), two-stage attribute contract (`#[Mutable(reason: '...')]` on properties + `#[Mutates(reason: '...')]` on mutating methods).

## Verification Methodology & Label Legend

Every factual claim in this report was checked directly against Packagist JSON metadata and GitHub repository contents (tags, releases, `composer.json`, `.neon` configuration files, `README.md`, `docs/`, and PHP rule source files) on **2026-12-06** — **not** taken from `docs/design.md` claims.

- **`verified`** — Directly observed in the linked GitHub or Packagist source at the stated ref/tag.
- **`not-found`** — Checked in the package's `composer.json`, `README.md`, `.neon` configs, Packagist metadata, or `src/` tree and confirmed absent.

### Key Discrepancies vs. Initial Design Doc Assumptions

1. **`DaveLiddament/phpstan-architecture-rules` is unreleased and absent from Packagist** (`not-found` at [Packagist](https://packagist.org/packages/dave-liddament/phpstan-architecture-rules.json), HTTP 404; 0 tags/releases on GitHub as of 2026-12-06). Only its companion `dave-liddament/architecture-rules-attributes` package is published (`0.2.0`, `verified`).
2. **`DaveLiddament/phpstan-effect-system` requires PHP 8.4+ (`~8.4.0 || ~8.5.0`)** (`verified`), excluding our target PHP 8.3 baseline, and is explicitly marked `"Stability: experimental"` (pre-1.0).
3. **`Phauthentic/phpstan-rules` omits both `require` and `license` from `composer.json`** (`not-found` in `composer.json`; `phpstan/phpstan: ^2.1` is only in `require-dev`, and MIT license appears only in `LICENSE` and `README.md`, `verified`).

---

## Quick Comparison Matrix

| Candidate | Packagist | License | Latest Version & Date | PHPStan 2.x Constraint | PHP Constraint | Extension Installer | Stability / Relationship |
|---|---|---|---|---|---|---|---|
| **Phauthentic/phpstan-rules** | `phauthentic/phpstan-rules` (`verified`: [Packagist](https://packagist.org/packages/phauthentic/phpstan-rules)) | MIT in `LICENSE` (`verified`), `not-found` in `composer.json` | `1.10.0` (`2026-04-16` tag / `2026-04-25` GH release, `verified`: [Release](https://github.com/Phauthentic/phpstan-rules/releases/tag/1.10.0)) | `not-found` in `require`; `^2.1` in `require-dev` (`verified`: [composer.json](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/composer.json)) | `not-found` in `composer.json` (CI tests `8.3`, `8.4`, `verified`: [ci.yaml](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/.github/workflows/ci.yaml)) | None (`type: "library"`, no `.neon`, `verified`) | Do not depend on; optional **use alongside** |
| **shipmonk/phpstan-rules** | `shipmonk/phpstan-rules` (`verified`: [Packagist](https://packagist.org/packages/shipmonk/phpstan-rules)) | MIT (`verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json)) | `4.4.1` (`2026-10-01`, `verified`: [Release](https://github.com/shipmonk-rnd/phpstan-rules/releases/tag/4.4.1)) | `^2.1.33` (`master`: `^2.2.15`, `verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json)) | `^8.1` (`verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json)) | Yes (`rules.neon`, enables all rules by default, `verified`) | Stable; **use alongside** (do not depend on) |
| **phpstan/phpstan-strict-rules** | `phpstan/phpstan-strict-rules` (`verified`: [Packagist](https://packagist.org/packages/phpstan/phpstan-strict-rules)) | MIT (`verified`: [composer.json](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/composer.json)) | `2.1.3` (`2026-12-03`, `verified`: [Release](https://github.com/phpstan/phpstan-strict-rules/releases/tag/2.1.3)) | `^2.3` (`2.0.12` used `^2.1.52`, `2.0.0` used `^2.0`, `verified`: [Packagist JSON](https://packagist.org/packages/phpstan/phpstan-strict-rules.json)) | `^7.4 || ^8.0` (`verified`: [composer.json](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/composer.json)) | Yes (`rules.neon`, alters core params, `verified`) | Stable; **use alongside** (do not depend on) |
| **DaveLiddament/phpstan-architecture-rules** | `not-found` (HTTP 404 on 2026-12-06: [Packagist JSON](https://packagist.org/packages/dave-liddament/phpstan-architecture-rules.json)) | MIT (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/composer.json)) | `not-found` (0 tags/releases; `main` HEAD `e6685deca6` on `2026-11-06`, `verified`: [Repo](https://github.com/DaveLiddament/phpstan-architecture-rules)) | `^2.1` on `main` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/composer.json)) | `~8.3.0 || ~8.4.0 || ~8.5.0` on `main` (`verified`) | Yes (`extension.neon`, `verified`) | Unreleased; **do not depend on** (optional **use alongside** if adopted) |
| **DaveLiddament/phpstan-effect-system** | `dave-liddament/phpstan-effect-system` (`verified`: [Packagist](https://packagist.org/packages/dave-liddament/phpstan-effect-system)) | MIT (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json)) | `0.2.0` (`2026-10-09`, `verified`: [Release](https://github.com/DaveLiddament/phpstan-effect-system/releases/tag/0.2.0)) | `^2.2` (`main`: `^2.2.6`, `verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json)) | `~8.4.0 || ~8.5.0` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json)) | Yes (`extension.neon`, `verified`) | Experimental pre-1.0 & PHP 8.4+; **do not depend on** (optional **use alongside**; Research ref) |

---

## 1. Phauthentic/phpstan-rules

### Metadata & Packaging
- **Repository:** `https://github.com/Phauthentic/phpstan-rules` (`master` is at `1.10.0`, `ahead_by: 0`, 3 stars, not archived, `verified`: [Repo](https://github.com/Phauthentic/phpstan-rules))
- **Packagist:** `phauthentic/phpstan-rules` (`verified`: [Packagist](https://packagist.org/packages/phauthentic/phpstan-rules))
- **License:** MIT in [LICENSE](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/LICENSE) and [README.md](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/README.md) (`verified`); `license` field is `not-found` in [composer.json](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/composer.json) (Packagist reports `license: []`, `verified`).
- **Latest Version & Release Date:** `1.10.0` — Packagist timestamp `2026-04-16T16:55:32+00:00` (`verified`: [Packagist JSON](https://packagist.org/packages/phauthentic/phpstan-rules.json)), GitHub Release published `2026-04-25` (`verified`: [Release 1.10.0](https://github.com/Phauthentic/phpstan-rules/releases/tag/1.10.0)).
- **PHPStan Compatibility:** `require` is `not-found` in [composer.json](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/composer.json) (`require: None` on Packagist). `"phpstan/phpstan": "^2.1"` is listed under `require-dev` only (`verified`). Package `type` is `"library"` with no `extra.phpstan.includes` and no bundled `.neon` preset (`verified`).
- **PHP Requirement:** `not-found` in `composer.json` or `README.md`. GitHub Actions workflow runs PHPUnit on PHP `'8.3'` and `'8.4'` and PHPStan/PHPCS on `'8.4'` (`verified`: [ci.yaml](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/.github/workflows/ci.yaml)).

### Relevant Rules for MVP
1. **`Phauthentic\PHPStanRules\Architecture\ClassMustBeReadonlyRule`** (`verified`: [ClassMustBeReadonlyRule.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/ClassMustBeReadonlyRule.php), [docs](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/docs/rules/Class-Must-Be-Readonly-Rule.md))
   - **Error identifier:** `phauthentic.architecture.classMustBeReadonly` (`verified`).
   - **What it detects:** Evaluates `PhpParser\Node\Stmt\Class_` nodes; if the resolved FQCN matches any regex in `$patterns` and `!$node->isReadonly()`, reports `Class %s must be readonly.`. Anonymous classes are skipped (`resolveFullClassName()` returns `null`, `verified`: [ClassNameResolver.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/ClassNameResolver.php)). Does not inspect individual properties, promoted properties, or PHPDoc `@readonly`/`@immutable`.
   - **Configuration / disable individually:** Registered manually per rule service in user's `phpstan.neon` under `services` with `patterns` argument; enabled/disabled individually by adding/removing the service entry (`verified`).
   - **Attribute-based exemptions:** `not-found` (none supported). A class cannot opt a single property into `#[Mutable]` because the rule enforces the class-level `readonly` keyword.

2. **`Phauthentic\PHPStanRules\Architecture\ForbiddenAccessorsRule`** (`verified`: [ForbiddenAccessorsRule.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/ForbiddenAccessorsRule.php), [docs](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/docs/rules/Forbidden-Accessors-Rule.md))
   - **Error identifier:** `phauthentic.architecture.forbiddenAccessors` — single shared identifier for both getters and setters (`verified`).
   - **What it detects:** On named `Class_` nodes matching `$classPatterns`, iterates `$node->getMethods()`. Checks visibility against `$visibility` (code `VALID_VISIBILITIES` accepts `['public', 'protected', 'private']`, default `['public']`; docs mention only `public` and `protected`, `verified`). Matches `/^get[A-Z]/` when `$forbidGetters` is `true` (default `true`) and `/^set[A-Z]/` when `$forbidSetters` is `true` (default `true`).
   - **Gaps vs. `functional.noSetter`:** Does **not** forbid `__set()`, does **not** normalize PHP method name casing (misses `SetName()` or `setname()`), skips anonymous classes, and shares one error identifier across getters and setters (requiring config/message filtering if suppressing only setters).
   - **Configuration / disable individually:** Registered individually under `services` with `classPatterns`, `forbidGetters`, `forbidSetters`, `visibility` (`verified`).
   - **Attribute-based exemptions:** `not-found` (none supported).

3. **Other inspected rules (non-matching):**
   - `Phauthentic\PHPStanRules\Architecture\ForbiddenStaticMethodsRule` (`phauthentic.architecture.forbiddenStaticMethods`, `verified`: [ForbiddenStaticMethodsRule.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/ForbiddenStaticMethodsRule.php)) inspects `StaticCall` nodes only, not static property declarations.
   - `Phauthentic\PHPStanRules\Architecture\PropertyMustMatchRule` (`phauthentic.architecture.propertyMustMatch`, `verified`: [PropertyMustMatchRule.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/PropertyMustMatchRule.php)) checks named property presence, stringified AST type, and visibility per class regex — does not enforce `readonly` or mutation constraints.
   - `Phauthentic\PHPStanRules\Architecture\AttributeRule` (`verified`: [AttributeRule.php](https://github.com/Phauthentic/phpstan-rules/blob/1.10.0/src/Architecture/AttributeRule.php)) checks regex-matched forbidden/allowed/required attributes on classes/methods/properties — cannot enforce conditional rules like "property must be `readonly` OR `#[Mutable(reason: '...')]` with non-empty reason and `private` visibility".

### Overlap Verdict per MVP Rule ID

| MVP Rule ID | Coverage Verdict | Duplicate Diagnostic Risk | Details |
|---|---|---|---|
| `functional.requireReadonly` | `partially covered` | **Yes** (if both enabled on overlapping classes) | `ClassMustBeReadonlyRule` enforces class-level `readonly` via regexes, cannot allow a single `#[Mutable]` property, ignores anonymous classes and `@readonly`/`@immutable`. |
| `functional.invalidMutable` | `not covered` | No | No knowledge of `#[Mutable]` / `#[Mutates]` attributes. |
| `functional.explicitMutation` | `not covered` | No | Does not inspect property write AST nodes (`Assign`, `AssignOp`, `PreInc`, etc.). |
| `functional.noSetter` | `partially covered` | **Yes** (on `public`/`protected` `set[A-Z]*` methods) | `ForbiddenAccessorsRule` (with `forbidSetters: true`) detects `/^set[A-Z]/`, but misses `__set()`, case variants (`SetFoo`), and anonymous classes, and shares one ID with getters. |
| `functional.noReference` | `not covered` | No | No reference-checking rule exists (`not-found` in [src/](https://github.com/Phauthentic/phpstan-rules/tree/1.10.0/src)). |
| `functional.mutableStaticState` | `not covered` | No | `ForbiddenStaticMethodsRule` checks calls only, not static property declarations. |

### Stability & Relationship Verdict
- **Stability:** Low packaging maturity (`composer.json` lacks `require` and `license`, no `.neon` extension integration, regex-based class matching, 3 GitHub stars).
- **Relationship:** **Do not depend on; optional use alongside.** Do not add to `phpstan-functional/rules` `composer.json`. If a user already enables `ClassMustBeReadonlyRule` or `ForbiddenAccessorsRule` on the same namespace, advise disabling them for scopes managed by `phpstan-functional` to avoid duplicate diagnostics.

---

## 2. shipmonk/phpstan-rules

### Metadata & Packaging
- **Repository:** `https://github.com/shipmonk-rnd/phpstan-rules` (157 stars, not archived, `verified`: [Repo](https://github.com/shipmonk-rnd/phpstan-rules))
- **Packagist:** `shipmonk/phpstan-rules` (`verified`: [Packagist](https://packagist.org/packages/shipmonk/phpstan-rules))
- **License:** MIT (`verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json), [LICENSE](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/LICENSE))
- **Latest Version & Release Date:** `4.4.1` released `2026-10-01` (`verified`: [Release 4.4.1](https://github.com/shipmonk-rnd/phpstan-rules/releases/tag/4.4.1), Packagist `2026-10-01T13:39:05+00:00`).
- **PHPStan Compatibility:** Supports PHPStan 2.x — `"phpstan/phpstan": "^2.1.33"` in `4.4.1` (`verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json); `dev-master` requires `"^2.2.15"` as of 2026-12-04, `verified`). `type: "phpstan-extension"`, `extra.phpstan.includes: ["rules.neon"]`.
- **PHP Requirement:** `"php": "^8.1"` in `4.4.1` (`verified`: [composer.json](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/composer.json)).

### Relevant Rules for MVP (and Next/Experimental)
1. **`ShipMonk\PHPStan\Rule\EnforceReadonlyPublicPropertyRule`** (`verified`: [EnforceReadonlyPublicPropertyRule.php](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/src/Rule/EnforceReadonlyPublicPropertyRule.php))
   - **Error identifier:** `shipmonk.publicPropertyNotReadonly` (`verified`).
   - **What it detects:** Inspects `PHPStan\Node\ClassPropertyNode`. Reports `Public property \`{$node->getName()}\` not marked as readonly.` only when PHP supports `readonly` properties and **all** of the following hold: property is `public`, non-static, not `readonly`, not in a `readonly` class, has a native type (`$node->getNativeType() !== null`), has no property hooks (`!$node->hasHooks()`), and has no asymmetric visibility (`!$node->isPrivateSet() && !$node->isProtectedSet()`). Optional `excludePropertyWithDefaultValue` (default `false`) skips properties with default values.
   - **Gaps vs. `functional.requireReadonly`:** Ignores all `private` and `protected` properties, untyped `public` properties, asymmetric-visibility properties, and PHPDoc `@readonly`/`@immutable`.
   - **Configuration / disable individually:** Toggleable via `parameters.shipmonkRules.enforceReadonlyPublicProperty.enabled: false` (default `%shipmonkRules.enableAllRules%`, which is `true`) or globally via `shipmonkRules.enableAllRules: false` (`verified`: [rules.neon](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/rules.neon)).
   - **Attribute-based exemptions:** `not-found` (none supported).

2. **`ShipMonk\PHPStan\Rule\ForbidUnsetClassFieldRule`** (`verified`: [ForbidUnsetClassFieldRule.php](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/src/Rule/ForbidUnsetClassFieldRule.php))
   - **Error identifier:** `shipmonk.unsettingClassProperty` (`verified`).
   - **What it detects:** Inspects `PhpParser\Node\Stmt\Unset_`. Flags any `unset(...)` expression whose target item is `PhpParser\Node\Expr\PropertyFetch` (e.g., `unset($this->field)` or `unset($other->field)`). Does **not** match `ArrayDimFetch` (`unset($this->items[0])`, `verified`).
   - **Configuration / disable individually:** Toggleable via `parameters.shipmonkRules.forbidUnsetClassField.enabled` (`verified`: [rules.neon](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/rules.neon)).
   - **Attribute-based exemptions:** `not-found` (unconditionally forbids unsetting any object property, even on a `#[Mutates]` method).

3. **Adjacent non-MVP rules inspected:**
   - `ShipMonk\PHPStan\Rule\ForbidVariableTypeOverwritingRule` (`shipmonk.variableTypeOverwritten`, `verified`: [ForbidVariableTypeOverwritingRule.php](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/src/Rule/ForbidVariableTypeOverwritingRule.php)): Inspects `Assign` to local `Variable` nodes and forbids overwriting a variable with an incompatible type (allows same-type reassignment, narrowing, and generalization). Loosely adjacent to Experimental `functional.noReassignment`, not MVP.
   - `ForbidNullInAssignOperationsRule` and `UselessPrivatePropertyDefaultValueRule` (`verified`: [README.md](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/README.md)): Neither covers `readonly`, setters, references, static state, or general `$this` property mutation.

### Overlap Verdict per MVP Rule ID

| MVP Rule ID | Coverage Verdict | Duplicate Diagnostic Risk | Details |
|---|---|---|---|
| `functional.requireReadonly` | `partially covered` | **Yes** (on non-readonly `public` typed non-hook properties) | `EnforceReadonlyPublicPropertyRule` covers only `public` non-static typed properties without hooks/asymmetric visibility; misses `private`/`protected` properties. Users running both should disable `shipmonkRules.enforceReadonlyPublicProperty.enabled: false`. |
| `functional.invalidMutable` | `not covered` | No | No attribute contract validation. |
| `functional.explicitMutation` | `partially covered` (very narrow) | **Yes** (narrow, on `unset($this->prop)` only) | `ForbidUnsetClassFieldRule` flags `unset($obj->prop)` unconditionally (`shipmonk.unsettingClassProperty`); does not detect `=`, `+=`, `++`, `[] =`, `??=`, or `unset($this->items[0])`. |
| `functional.noSetter` | `not covered` | No | No setter/accessor naming rule (`not-found` in [rules.neon](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/rules.neon)). |
| `functional.noReference` | `not covered` | No | No reference rule (`not-found` in [rules.neon](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/rules.neon)). |
| `functional.mutableStaticState` | `not covered` | No | No rule banning static properties (`not-found` in [rules.neon](https://github.com/shipmonk-rnd/phpstan-rules/blob/4.4.1/rules.neon)). |

### Stability & Relationship Verdict
- **Stability:** High (active 4.x series, strict CI & coverage checks, stable `shipmonkRules.*` NEON schema).
- **Relationship:** **Use alongside** (do not depend on). Adding `shipmonk/phpstan-rules` as a Composer dependency would pull ~37 unrelated opinionated rules and auto-enable them via `phpstan/extension-installer` (`extra.phpstan.includes: ["rules.neon"]`). Document `shipmonkRules.enforceReadonlyPublicProperty.enabled: false` for users who run both packages.

---

## 3. phpstan/phpstan-strict-rules

### Metadata & Packaging
- **Repository:** `https://github.com/phpstan/phpstan-strict-rules` (default branch `2.1.x`, 720 stars, `verified`: [Repo](https://github.com/phpstan/phpstan-strict-rules))
- **Packagist:** `phpstan/phpstan-strict-rules` (`verified`: [Packagist](https://packagist.org/packages/phpstan/phpstan-strict-rules))
- **License:** MIT (`verified`: [composer.json](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/composer.json), [LICENSE](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/LICENSE))
- **Latest Version & Release Date:** `2.1.3` released `2026-12-03` (`verified`: [Release 2.1.3](https://github.com/phpstan/phpstan-strict-rules/releases/tag/2.1.3), Packagist `2026-12-03T16:54:08+00:00`).
- **PHPStan Compatibility:** Supports PHPStan 2.x — `2.1.3` requires `"phpstan/phpstan": "^2.3"` (`verified`: [composer.json](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/composer.json)). Earlier `2.0.x` releases support lower 2.x minors (`2.0.12` on `2026-07-19` required `"^2.1.52"`, `2.0.0` on `2024-10-26` required `"^2.0"`, `verified`: [Packagist JSON](https://packagist.org/packages/phpstan/phpstan-strict-rules.json)). `type: "phpstan-extension"`, `extra.phpstan.includes: ["rules.neon"]`.
- **PHP Requirement:** `"php": "^7.4 || ^8.0"` (`verified`: [composer.json](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/composer.json)).

### Relevant Rules for MVP (and Next/Experimental)
Inspection of [rules.neon](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/rules.neon) and [README.md](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/README.md) (`verified`) confirms **no rules** for `readonly` properties/classes, forbidden setters, `&` reference prohibition, static property declaration prohibition, or general property mutation.

The only rules touching adjacent constructs are:
1. **`PHPStan\Rules\VariableVariables\VariablePropertyFetchRule`** (`verified`: [VariablePropertyFetchRule.php](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/src/Rules/VariableVariables/VariablePropertyFetchRule.php))
   - **Error identifier:** `property.dynamicName` (`verified`).
   - **What it detects:** Flags `PropertyFetch` nodes with non-`Identifier` names (e.g., `$this->{$name}`) when the property name is not a literal string and the receiver is not a universal object crate or `SimpleXMLElement`. Because `$this->{$name} = 1` contains a `PropertyFetch`, it flags dynamic property writes (as well as reads).
   - **Configuration / disable individually:** Toggleable via `parameters.strictRules.noVariableVariables: false` (or `strictRules.allRules: false`, `verified`: [rules.neon](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/rules.neon)).
   - **Attribute-based exemptions:** `not-found` (none supported).

2. **Other inspected rules (non-overlapping with MVP):**
   - `VariableStaticPropertyFetchRule` (`staticProperty.dynamicName`, `verified`: [VariableStaticPropertyFetchRule.php](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/src/Rules/VariableVariables/VariableStaticPropertyFetchRule.php)): Flags dynamic `Foo::$$bar` access only, not static property declarations.
   - `OverwriteVariablesWithForeachRule` (`foreach.keyOverwrite` / `foreach.valueOverwrite`), `OverwriteVariablesWithForLoopInitRule` (`for.variableOverwrite`), `DisallowedImplicitArrayCreationRule` (`variable.implicitArray`), `ClosureUsesThisRule` (`closure.useThis`): Local variable/loop/closure hygiene; no overlap with the 6 MVP rules.
   - `rules.neon` also alters 13 PHPStan core parameters (e.g., `polluteScopeWithBlock: false`, `checkDynamicProperties: true`, `reportMaybesInMethodSignatures: true`) even when `strictRules.allRules: false` (`verified`: [rules.neon](https://github.com/phpstan/phpstan-strict-rules/blob/2.1.3/rules.neon)).

### Overlap Verdict per MVP Rule ID

| MVP Rule ID | Coverage Verdict | Duplicate Diagnostic Risk | Details |
|---|---|---|---|
| `functional.requireReadonly` | `not covered` | No | No readonly rule (`not-found`). |
| `functional.invalidMutable` | `not covered` | No | No attribute contract validation. |
| `functional.explicitMutation` | `partially covered` (very narrow) | **Yes** (narrow, on dynamic `$this->{$name} = ...` only) | `VariablePropertyFetchRule` (`property.dynamicName`) flags non-literal `$this->{$name}` accesses; does not flag static property writes (`$this->count = 1`, etc.). |
| `functional.noSetter` | `not covered` | No | No setter/accessor rule (`not-found`). |
| `functional.noReference` | `not covered` | No | No reference rule (`not-found`). |
| `functional.mutableStaticState` | `not covered` | No | No static property declaration ban (`not-found`). |

### Stability & Relationship Verdict
- **Stability:** Very high (first-party PHPStan extension).
- **Relationship:** **Use alongside** (do not depend on). Requiring `phpstan/phpstan-strict-rules` as a dependency would force global core parameter overrides and 19 strict rules onto users via `extension-installer`, and `2.1.3` forces `phpstan/phpstan: ^2.3`. Coexists cleanly with `phpstan-functional` as an optional user-installed package.

---

## 4. DaveLiddament/phpstan-architecture-rules

### Metadata & Packaging
- **Repository:** `https://github.com/DaveLiddament/phpstan-architecture-rules` (default branch `main`, HEAD `e6685deca6` pushed `2026-11-06T13:31:42Z`, 0 stars, `verified`: [Repo](https://github.com/DaveLiddament/phpstan-architecture-rules))
- **Packagist:** `not-found` — `https://packagist.org/packages/dave-liddament/phpstan-architecture-rules.json` returned HTTP 404 on 2026-12-06 (`verified`). Only its companion package `dave-liddament/architecture-rules-attributes` is on Packagist (latest `0.2.0` on `2026-10-10`, requires `php: ~8.3.0 || ~8.4.0 || ~8.5.0`, `verified`: [Packagist](https://packagist.org/packages/dave-liddament/architecture-rules-attributes)).
- **License:** MIT (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/composer.json), [LICENSE.md](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/LICENSE.md))
- **Latest Version & Release Date:** `not-found` — zero GitHub tags and zero GitHub releases as of 2026-12-06 (`verified`).
- **PHPStan Compatibility:** `"phpstan/phpstan": "^2.1"` on `main`, plus `"dave-liddament/architecture-rules-attributes": "^0.2"` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/composer.json)). `type: "phpstan-extension"`, `extra.phpstan.includes: ["extension.neon"]`.
- **PHP Requirement:** `"php": "~8.3.0 || ~8.4.0 || ~8.5.0"` on `main` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/composer.json)).

### Relevant Rules for MVP (and Next)
1. **Role Declaration Rules requiring `final readonly`** (`verified`: [AbstractDeclarationRule.php](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/AbstractDeclarationRule.php), [README.md](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/README.md)):
   - Six rules extend `AbstractDeclarationRule` with `mustBeReadonly() === true`:
     - `ValueObjectDeclarationRule` (`valueObject.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/ValueObjectDeclarationRule.php))
     - `ViewModelDeclarationRule` (`viewModel.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/ViewModelDeclarationRule.php))
     - `ServiceDeclarationRule` (`service.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/ServiceDeclarationRule.php))
     - `RepositoryDeclarationRule` (`repository.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/RepositoryDeclarationRule.php))
     - `ConfigProviderDeclarationRule` (`configProvider.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/ConfigProviderDeclarationRule.php))
     - `QueueProcessorDeclarationRule` (`queueProcessor.finalReadonly`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/QueueProcessorDeclarationRule.php))
   - **What they detect:** Check `InClassNode` only when `$this->roleResolver->plays($reflection, $this->getRole())` is true (via role attributes from `architecture-rules-attributes`, `roleAliases`, or Symfony/Doctrine presets). Require `$reflection->isFinalByKeyword()` and `$reflection->getNativeReflection()->isReadOnly()`. Note that `DtoDeclarationRule` (`dto.final`) and `EntityDeclarationRule` (`entity.final`) do **not** require `readonly` (`verified`).
   - **Configuration / disable individually:** Each role group is toggleable via `parameters.architecture.roles.<role>: false` (e.g., `roles.valueObject: false`) or bypassed via `ignoredNamespaces` (`verified`: [extension.neon](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/extension.neon)).
   - **Attribute-based exemptions:** `not-found` for property-level `#[Mutable]` exemptions.

2. **Adjacent non-MVP rules (relevant to Next `functional.noMutablePropertyType`):**
   - `ValueObjectPropertyTypeRule` (`valueObject.propertyType`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/ValueObjectPropertyTypeRule.php)), `ViewModelPropertyTypeRule` (`viewModel.propertyType`), and `ConfigProviderPropertyTypeRule` (`configProvider.propertyType`), extending `AbstractValuePropertyTypeRule` ([source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Roles/AbstractValuePropertyTypeRule.php)): Enforce that properties on those roles are primitives, `\DateTimeImmutable`, enums, same-role classes, or `list<>`s of them (disqualifying `\DateTime` and non-list arrays).
   - `CrossDomainRepositoryWriteRule` (`architecture.repositoryWrite`, [source](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/src/Rules/Boundaries/CrossDomainRepositoryWriteRule.php)): Forbids cross-domain calls to repository methods not starting with `find*`/`get*`/`has*`/`is*` — an architectural boundary check, not general mutation detection.

### Overlap Verdict per MVP Rule ID

| MVP Rule ID | Coverage Verdict | Duplicate Diagnostic Risk | Details |
|---|---|---|---|
| `functional.requireReadonly` | `partially covered` | **Yes** (on non-readonly classes carrying `#[ValueObject]`, `#[Service]`, etc.) | Applies only to classes assigned one of the 6 `final readonly` roles; also mandates `final` (which `phpstan-functional` does not) and cannot allow `#[Mutable]` properties. |
| `functional.invalidMutable` | `not covered` | No | No `#[Mutable]`/`#[Mutates]` attributes. |
| `functional.explicitMutation` | `not covered` | No | No AST property-mutation detection (`CrossDomainRepositoryWriteRule` checks method name prefixes across domains only). |
| `functional.noSetter` | `not covered` | No | No setter ban rule (`not-found` in [extension.neon](https://github.com/DaveLiddament/phpstan-architecture-rules/blob/main/extension.neon)). |
| `functional.noReference` | `not covered` | No | No reference rule (`not-found`). |
| `functional.mutableStaticState` | `not covered` | No | No static property ban (`not-found`). |

### Stability & Relationship Verdict
- **Stability:** **Not stable / unreleased** (no Packagist release, 0 GitHub tags/releases, coupled to pre-1.0 `architecture-rules-attributes: ^0.2`, opinionated Symfony/Doctrine/DDD role system requiring every `App\` class to carry a role by default).
- **Relationship:** **Do not depend on.** If a user independently installs it alongside `phpstan-functional`, it will duplicate diagnostics on non-readonly classes with `final readonly` roles inside shared namespaces. Keep `AbstractValuePropertyTypeRule` in mind purely as design inspiration for Next (`functional.noMutablePropertyType`).

---

## 5. DaveLiddament/phpstan-effect-system

### Metadata & Packaging
- **Repository:** `https://github.com/DaveLiddament/phpstan-effect-system` (default branch `main`, HEAD `9f800ecd78` on `2026-12-01`, 27 stars, `verified`: [Repo](https://github.com/DaveLiddament/phpstan-effect-system))
- **Packagist:** `dave-liddament/phpstan-effect-system` (`verified`: [Packagist](https://packagist.org/packages/dave-liddament/phpstan-effect-system))
- **License:** MIT (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json), [LICENSE.md](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/LICENSE.md))
- **Latest Version & Release Date:** `0.2.0` released `2026-10-09` (`verified`: [Release 0.2.0](https://github.com/DaveLiddament/phpstan-effect-system/releases/tag/0.2.0), Packagist `2026-10-09T13:30:51+00:00`). README explicitly warns: `"Stability: experimental. This package is pre-1.0. The attribute API, configuration schema and error identifiers may change in any release."` (`verified`: [README.md](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/README.md)).
- **PHPStan Compatibility:** Supports PHPStan 2.x — `"phpstan/phpstan": "^2.2"` in `0.2.0` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json); `main` requires `"^2.2.6"`). `type: "phpstan-extension"`, `extra.phpstan.includes: ["extension.neon"]`.
- **PHP Requirement:** `"php": "~8.4.0 || ~8.5.0"` in both `0.2.0` and `main` (`verified`: [composer.json](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/composer.json)) — **does not support PHP 8.3**.

### Relevant Rules for MVP (and Research)
1. **`DaveLiddament\PhpstanEffectSystem\Rules\EffectSystemRule`** (`verified`: [EffectSystemRule.php](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/src/Rules/EffectSystemRule.php))
   - **Error identifiers:** `effects.violation`, `effects.contradiction`, `effects.invalidExemption`, `effects.unusedExemption`, `effects.unusedExclusion`, `effects.unknownEffect` (`verified`: [README.md](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/README.md), [EffectSystemRule.php](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/src/Rules/EffectSystemRule.php)).
   - **What it detects:** `Rule<CollectedDataNode>` performing closed-world whole-project call-graph reachability from `#[Effect('name')]` / `stubs` (and on `main`, `sources` config and `EffectInferrer` services, `verified`: [EffectInferrer.php](https://github.com/DaveLiddament/phpstan-effect-system/blob/main/src/Inference/EffectInferrer.php)) to `#[EffectFree('name')]` sinks or pattern-matched `effects.rules`.
   - **What it does NOT detect:** Performs **no** AST detection of property mutations (`$this->x = ...`), `readonly` declarations, setter names, `&` references, or static property declarations. Also returns `[]` during single-file analysis (`if ($node->isOnlyFilesAnalysis()) return [];`, `verified`), and documents silent false negatives for magic `__set`/`__clone`, variable/string/array callables, `mixed`/`object` receivers, and PHP 8.4 property hooks (`verified`: [README.md](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/README.md)).
   - **Configuration / disable individually:** Registered unconditionally in [extension.neon](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/extension.neon) (`no` boolean enable/disable parameter found in `parametersSchema.effects`, `verified`).
   - **Attribute-based exemptions:** Provides `#[ExemptFromEffectRule('name', reason: '...')]` (requires non-empty `reason` param in constructor, exempts pattern rules only, not own/inherited `#[EffectFree]`, `verified`: [ExemptFromEffectRule.php](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/src/Attributes/ExemptFromEffectRule.php)) and `#[HandlesEffect('name')]` (discharges callee effects, [HandlesEffect.php](https://github.com/DaveLiddament/phpstan-effect-system/blob/0.2.0/src/Attributes/HandlesEffect.php)). Does not support property-level `#[Mutable]`.

### Overlap Verdict per MVP Rule ID

| MVP Rule ID | Coverage Verdict | Duplicate Diagnostic Risk | Details |
|---|---|---|---|
| `functional.requireReadonly` | `not covered` | No | Does not inspect properties or `readonly`. |
| `functional.invalidMutable` | `not covered` | No | Validates its own `Effect*` attributes only (`effects.unknownEffect`, etc.). |
| `functional.explicitMutation` | `not covered` | No | Does not detect AST property writes; only propagates user-declared/configured effects across call edges. |
| `functional.noSetter` | `not covered` | No | Does not forbid setter methods. |
| `functional.noReference` | `not covered` | No | Does not forbid `&` references. |
| `functional.mutableStaticState` | `not covered` | No | Does not forbid static property declarations. |

### Stability & Relationship Verdict
- **Stability:** **Experimental (`0.2.0`)** — breaking changes to attributes, config schema, and error identifiers explicitly expected before `1.0`, plus PHP `8.4`/`8.5`-only constraint (incompatible with our PHP 8.3 target) and single-package dev-only attribute distribution (incompatible with `docs/design.md` §3).
- **Relationship:** **Do not depend on for MVP; optional use alongside** on PHP 8.4+ projects. Re-evaluate only during Research phase (`functional.hiddenMutation`, `docs/design.md` §6.4).

---

## Cross-Package MVP Overlap Summary

| MVP Rule ID | Phauthentic (`1.10.0`) | ShipMonk (`4.4.1`) | phpstan-strict-rules (`2.1.3`) | Architecture Rules (`main`) | Effect System (`0.2.0`) |
|---|---|---|---|---|---|
| `functional.requireReadonly` | **partially covered** (class-level regex; **dup risk**) | **partially covered** (`public` typed only; **dup risk**) | `not covered` | **partially covered** (6 role attributes only; **dup risk**) | `not covered` |
| `functional.invalidMutable` | `not covered` | `not covered` | `not covered` | `not covered` | `not covered` |
| `functional.explicitMutation` | `not covered` | **partially covered** (`unset($obj->prop)` only; **narrow dup risk**) | **partially covered** (`$this->{$name}` dynamic fetch; **narrow dup risk**) | `not covered` | `not covered` |
| `functional.noSetter` | **partially covered** (`set[A-Z]*` only, no `__set`; **dup risk**) | `not covered` | `not covered` | `not covered` | `not covered` |
| `functional.noReference` | `not covered` | `not covered` | `not covered` | `not covered` | `not covered` |
| `functional.mutableStaticState` | `not covered` | `not covered` | `not covered` | `not covered` | `not covered` |

## Package Relationship Verdict (Dependency vs. Use Alongside)

**`phpstan-functional/rules` should take zero Composer dependencies on any of the 5 evaluated rule packages.**

1. **No package covers the core contract:** None enforces private/protected readonly-by-default with opt-in `#[Mutable(reason: '...')]`, validates `#[Mutable]`/`#[Mutates]`, tracks direct `$this` AST mutations, or bans `&` references and static properties.
2. **Global side effects from `phpstan/extension-installer`:** `shipmonk/phpstan-rules`, `phpstan/phpstan-strict-rules`, `phpstan-architecture-rules`, and `phpstan-effect-system` all declare `extra.phpstan.includes`, automatically activating unrelated rules (and for `phpstan-strict-rules`, overriding 13 PHPStan core parameters) if pulled as Composer dependencies.
3. **Constraint & stability mismatches:** `phpstan-architecture-rules` is unreleased (`not-found` on Packagist); `phpstan-effect-system` is experimental (`0.2.0`) and drops PHP 8.3; `Phauthentic/phpstan-rules` lacks `require`/`license` in `composer.json`; `phpstan-strict-rules:2.1.3` pins `phpstan/phpstan: ^2.3`.
4. **Coexistence guidance:** All stable packages (`shipmonk/phpstan-rules`, `phpstan/phpstan-strict-rules`, and optionally `phauthentic/phpstan-rules`) should be **use alongside** recommendations in docs, with explicit instructions to disable `shipmonkRules.enforceReadonlyPublicProperty` (and avoid overlapping Phauthentic `ClassMustBeReadonlyRule` / `ForbiddenAccessorsRule` regexes) on namespaces checked by `phpstan-functional`.

---

## Final Recommendation Table (MVP Rules)

| MVP Rule ID | Recommendation | One-Line Reason |
|---|---|---|
| `functional.requireReadonly` | **implement custom** (coexist) | No candidate enforces `private`/`protected` readonly-by-default with `#[Mutable]` opt-in; advise disabling ShipMonk `enforceReadonlyPublicProperty` on shared scopes. |
| `functional.invalidMutable` | **implement custom** | No existing package validates `#[Mutable]` / `#[Mutates]` attribute placement, non-empty reasons, or `readonly` contradictions. |
| `functional.explicitMutation` | **implement custom** (coexist) | No candidate checks `$this` AST mutations (`=`, `+=`, `++`, `[] =`, `??=`, `unset($this->items[0])`); document narrow coexistence on `unset($this->prop)` and `$this->{$name}`. |
| `functional.noSetter` | **implement custom** (coexist) | Only Phauthentic checks `set[A-Z]*`, but it misses `__set()` and case variants, shares its error ID with getters, and has broken `composer.json` metadata. |
| `functional.noReference` | **implement custom** | Completely uncovered across all 5 evaluated packages (`not-found` in every repo). |
| `functional.mutableStaticState` | **implement custom** | Completely uncovered across all 5 evaluated packages (`not-found` in every repo). |
