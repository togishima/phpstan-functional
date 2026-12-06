# Codex independent review — P0 spike (2026-12-06)

Reviewer: Codex (read-only session; its own phpunit run could not complete in its
sandbox — PHPStan cache lock files under /tmp were not writable there: 10 errors +
4 integration failures, 32 tests passed. The host run of the same suite passes
44/44, so the ADR's green claim stands; this review's code findings are unaffected.)

**Blocker**

1. **The P0 OSS verification required by the design remains incomplete.** [design.md](/home/hatch/workspace/phpstan-functional/docs/design.md:438) §14 requires installing the candidate packages and running a minimal fixture, rather than relying on README descriptions. The [ADR](/home/hatch/workspace/phpstan-functional/docs/adr/0001-p0-feasibility.md:18) explicitly says none was installed. Its comparison and decision are useful research, but they do not meet that P0 verification requirement.

**Should fix**

2. **The probe itself uses a non-BC-covered PHPStan API.** [WriteNodeProbeRule.php](/home/hatch/workspace/phpstan-functional/packages/rules/tests/Probe/WriteNodeProbeRule.php:11) imports `PropertyAssignNode` and calls its methods at line 50. The ADR correctly identifies it as non-`@api` and says production must not depend on it. The test suite nevertheless depends on its behavior, so a supported PHPStan upgrade can break the probe even if the public-API approach remains viable. Isolate that observation from the required public-API feasibility test.

3. **The closure claim is broader than the permission test.** The probe verifies `closure=yes` and the enclosing function name for both a closure and an arrow function, but verifies visibility of `#[Mutates]` inside an *annotated* enclosing method only for a normal closure. See [WriteNodeProbeTest.php](/home/hatch/workspace/phpstan-functional/packages/rules/tests/Probe/WriteNodeProbeTest.php:74) and [the ADR claim](/home/hatch/workspace/phpstan-functional/docs/adr/0001-p0-feasibility.md:139). Add an annotated arrow-function case before claiming both forms demonstrate permission inheritance.

4. **Path exclusions have untested portability and glob semantics.** [ScopeFilter.php](/home/hatch/workspace/phpstan-functional/packages/rules/src/Support/ScopeFilter.php:90) uses `fnmatch()` without `FNM_PATHNAME`, so `*` can match directory separators; a pattern intended for one directory can exclude deeper descendants. Its normalization also collapses a leading `//` to `/` at lines 144–160, which can alter a UNC path. Document the intended semantics and test supported platforms and patterns.

5. **An invalid-looking include can silently broaden scope to everything.** [ScopeFilter.php](/home/hatch/workspace/phpstan-functional/packages/rules/src/Support/ScopeFilter.php:118) discards empty or backslash-only namespace entries; if those are the only includes, line 72 treats the resulting list as “all namespaces.” The ADR documents this behavior, but a typo can unexpectedly enable the rule project-wide. Reject such entries or make the behavior prominent in configuration documentation.

**Notes**

- The readonly fixture and exact error-list assertion cover native readonly properties and classes, promoted properties, PHPDoc readonly, private-mutation allowance, and Mutable import aliases, FQCNs, and a foreign same-named attribute. [RequireReadonlyRuleTest.php](/home/hatch/workspace/phpstan-functional/packages/rules/tests/Rule/RequireReadonlyRuleTest.php:30) asserts messages, lines, and identifiers; its negative assertions are accompanied by positive cases.
- Namespace matching lowercases both sides and checks a `\` boundary, so `App\DomainExtra` does not match `App\Domain`. See [ScopeFilter.php](/home/hatch/workspace/phpstan-functional/packages/rules/src/Support/ScopeFilter.php:62). The NEON schema and relative-path registration are exercised by the integration test, although `expandRelativePaths` remains the undocumented extension mechanism acknowledged by the ADR.
- The trait probe has nonempty expected results for two using classes, including their class and trait contexts, so it is not vacuous. It supports the per-using-class result for that fixture; it does not establish every trait composition case. See [WriteNodeProbeTest.php](/home/hatch/workspace/phpstan-functional/packages/rules/tests/Probe/WriteNodeProbeTest.php:90).
- I ran `php8.4 vendor/bin/phpunit --do-not-cache-result`. It reached 44 tests, but PHPStan could not create its container cache lock files under `/tmp` in this read-only environment: **10 errors and 4 integration failures** resulted. The 32 tests completed before those failures passed. This run cannot independently confirm the ADR’s full-suite-green claim.
