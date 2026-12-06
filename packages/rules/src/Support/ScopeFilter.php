<?php

declare(strict_types=1);

namespace PhpstanFunctional\Support;

/**
 * Decides whether analysed code is subject to phpstan-functional rules.
 *
 * Decisions are made on the lexical scope of the diagnosed code (the namespace
 * the code is written in and the file it lives in), never on the namespace of a
 * referenced class.
 *
 * - Namespaces are compared on `\` boundaries and case-insensitively (like PHP):
 *   `App\Domain` matches `App\Domain` and `App\Domain\Order`, but not
 *   `App\DomainExtra`. Leading/trailing backslashes in configuration are ignored,
 *   while empty, whitespace-only, or backslash-only entries are rejected with an
 *   error rather than silently treated as "all namespaces".
 * - An empty includeNamespaces list (`[]`) means "every namespace, including the
 *   global namespace".
 * - Exclusions (namespaces and paths) always win over inclusions.
 * - excludePaths entries are directories or files (matched on `/` boundaries)
 *   or fnmatch() patterns when they contain `*`, `?` or `[`. Relative entries are
 *   resolved against $baseDirectory.
 * - fnmatch() is called without FNM_PATHNAME (matching PHPStan's own
 *   excludePaths), so `*` crosses `/`: `src/Legacy/*` excludes both
 *   `src/Legacy/A.php` and `src/Legacy/Sub/B.php`, and `src/*Generated/*`
 *   matches at any depth.
 * - normalizePath() converts `\` to `/` and collapses repeated slashes including
 *   leading `//` (matching PHPStan's FileHelper::normalizePath()). That is
 *   harmless on Linux (where `//` equals `/`) and symmetric across both sides
 *   for UNC inputs.
 */
final readonly class ScopeFilter
{
    /** @var list<string> lower-cased, trimmed namespaces */
    private array $includeNamespaces;

    /** @var list<string> lower-cased, trimmed namespaces */
    private array $excludeNamespaces;

    /** @var list<string> normalized absolute paths or patterns */
    private array $excludePaths;

    /**
     * @param list<string> $includeNamespaces
     * @param list<string> $excludeNamespaces
     * @param list<string> $excludePaths
     */
    public function __construct(
        array $includeNamespaces,
        array $excludeNamespaces,
        array $excludePaths,
        string $baseDirectory,
    ) {
        $this->includeNamespaces = self::normalizeNamespaces($includeNamespaces, 'functional.includeNamespaces');
        $this->excludeNamespaces = self::normalizeNamespaces($excludeNamespaces, 'functional.excludeNamespaces');
        $this->excludePaths = array_values(array_map(
            static fn (string $path): string => self::absolutePath($path, $baseDirectory),
            array_filter($excludePaths, static fn (string $path): bool => trim($path) !== ''),
        ));
    }

    /**
     * @param string|null $namespace lexical namespace of the code (null or '' for the global namespace)
     */
    public function isInScope(?string $namespace, string $file): bool
    {
        return $this->isNamespaceInScope($namespace) && !$this->isPathExcluded($file);
    }

    public function isNamespaceInScope(?string $namespace): bool
    {
        $namespace = strtolower(trim($namespace ?? '', '\\'));

        foreach ($this->excludeNamespaces as $excluded) {
            if (self::namespaceMatches($namespace, $excluded)) {
                return false;
            }
        }

        if ($this->includeNamespaces === []) {
            return true;
        }

        foreach ($this->includeNamespaces as $included) {
            if (self::namespaceMatches($namespace, $included)) {
                return true;
            }
        }

        return false;
    }

    public function isPathExcluded(string $file): bool
    {
        $file = self::normalizePath($file);

        foreach ($this->excludePaths as $excluded) {
            if (strpbrk($excluded, '*?[') !== false) {
                if (fnmatch($excluded, $file)) {
                    return true;
                }
                continue;
            }

            if ($file === $excluded || str_starts_with($file, rtrim($excluded, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $namespaces
     * @return list<string>
     */
    private static function normalizeNamespaces(array $namespaces, string $optionName): array
    {
        $normalized = [];
        foreach ($namespaces as $namespace) {
            // NEON single-quoted strings have no escapes, so the natural-looking
            // 'App\\Domain\\' arrives as App\\Domain\\. A namespace never has empty
            // segments, so collapsing repeated backslashes is lossless.
            $cleaned = (string) preg_replace('~\\\\+~', '\\', $namespace);
            $cleaned = strtolower(trim($cleaned, " \t\n\r\0\x0B\\"));
            if ($cleaned === '') {
                throw new \InvalidArgumentException(sprintf(
                    'Invalid %s entry %s: namespace must contain at least one non-backslash character (use an empty list [] to match all namespaces).',
                    $optionName,
                    var_export($namespace, true),
                ));
            }
            $normalized[] = $cleaned;
        }

        return array_values(array_unique($normalized));
    }

    private static function namespaceMatches(string $namespace, string $prefix): bool
    {
        return $namespace === $prefix || str_starts_with($namespace, $prefix . '\\');
    }

    private static function absolutePath(string $path, string $baseDirectory): string
    {
        $path = self::normalizePath($path);
        if (!str_starts_with($path, '/') && preg_match('~^[a-z]:/~i', $path) !== 1) {
            $path = rtrim(self::normalizePath($baseDirectory), '/') . '/' . $path;
        }

        return self::normalizePath($path);
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        // Collapsing leading '//' matches PHPStan's FileHelper::normalizePath():
        // harmless on Linux (where '//' equals '/') and symmetric across both sides for UNC paths.
        $isAbsolute = str_starts_with($path, '/');
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return ($isAbsolute ? '/' : '') . implode('/', $parts);
    }
}
