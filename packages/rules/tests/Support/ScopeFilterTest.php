<?php

declare(strict_types=1);

namespace PhpstanFunctional\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PhpstanFunctional\Support\ScopeFilter;

final class ScopeFilterTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>, list<string>, ?string, bool}>
     */
    public static function namespaceCases(): iterable
    {
        yield 'empty include = everything' => [[], [], 'Any\\Thing', true];
        yield 'empty include covers global namespace' => [[], [], null, true];
        yield 'empty include, empty-string namespace' => [[], [], '', true];
        yield 'exact match' => [['App\\Domain'], [], 'App\\Domain', true];
        yield 'sub-namespace' => [['App\\Domain'], [], 'App\\Domain\\Order', true];
        yield 'boundary: DomainExtra is not Domain' => [['App\\Domain'], [], 'App\\DomainExtra', false];
        yield 'boundary with trailing backslash in config' => [['App\\Domain\\'], [], 'App\\DomainExtra', false];
        yield 'trailing backslash in config still matches' => [['App\\Domain\\'], [], 'App\\Domain\\Order', true];
        yield 'leading backslash in config' => [['\\App\\Domain'], [], 'App\\Domain', true];
        yield 'parent namespace not included' => [['App\\Domain'], [], 'App', false];
        yield 'global namespace not included when include set' => [['App'], [], null, false];
        yield 'case-insensitive like PHP' => [['app\\domain'], [], 'App\\Domain\\Order', true];
        yield 'exclude wins over include' => [['App\\Domain'], ['App\\Domain\\Legacy'], 'App\\Domain\\Legacy\\Old', false];
        yield 'exclude boundary' => [['App\\Domain'], ['App\\Domain\\Legacy'], 'App\\Domain\\LegacyFree', true];
        yield 'exclude with empty include' => [[], ['Vendor'], 'Vendor\\Lib', false];
        yield 'exclude equal to include' => [['App'], ['App'], 'App\\X', false];
        yield 'multiple includes' => [['App\\Domain', 'App\\Billing'], [], 'App\\Billing\\Invoice', true];
        // NEON 'App\\Domain\\' (single-quoted) decodes to the literal App\\Domain\\ (doubled backslashes).
        yield 'doubled backslashes from NEON single quotes' => [['App\\\\Domain\\\\'], [], 'App\\Domain\\Order', true];
        yield 'doubled backslashes keep the boundary' => [['App\\\\Domain\\\\'], [], 'App\\DomainExtra', false];
        yield 'doubled backslashes in exclude' => [['App'], ['App\\\\Legacy'], 'App\\Legacy\\X', false];
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, string, string}>
     */
    public static function invalidNamespaceCases(): iterable
    {
        yield 'empty include entry' => [[''], [], 'functional.includeNamespaces', "''"];
        yield 'whitespace include entry' => [['   '], [], 'functional.includeNamespaces', "'   '"];
        yield 'single backslash include entry' => [['\\'], [], 'functional.includeNamespaces', "'\\\\'"];
        yield 'doubled backslash include entry' => [['\\\\'], [], 'functional.includeNamespaces', "'\\\\\\\\'"];
        yield 'spaces and backslashes include entry' => [[' \\ '], [], 'functional.includeNamespaces', "' \\\\ '"];
        yield 'mixed valid and empty include entry' => [['App\\Domain', ''], [], 'functional.includeNamespaces', "''"];
        yield 'empty exclude entry' => [[], [''], 'functional.excludeNamespaces', "''"];
        yield 'single backslash exclude entry' => [[], ['\\'], 'functional.excludeNamespaces', "'\\\\'"];
        yield 'doubled backslash exclude entry' => [[], ['\\\\'], 'functional.excludeNamespaces', "'\\\\\\\\'"];
    }

    /**
     * @param list<string> $include
     * @param list<string> $exclude
     */
    #[DataProvider('invalidNamespaceCases')]
    public function testInvalidNamespaceEntryThrows(
        array $include,
        array $exclude,
        string $expectedOption,
        string $expectedValueFragment,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedOption);
        $this->expectExceptionMessage($expectedValueFragment);

        new ScopeFilter($include, $exclude, [], '/project');
    }

    /**
     * @param list<string> $include
     * @param list<string> $exclude
     */
    #[DataProvider('namespaceCases')]
    public function testNamespaceScope(array $include, array $exclude, ?string $namespace, bool $expected): void
    {
        $filter = new ScopeFilter($include, $exclude, [], '/project');

        self::assertSame($expected, $filter->isNamespaceInScope($namespace));
    }

    /**
     * @return iterable<string, array{list<string>, string, bool}>
     */
    public static function pathCases(): iterable
    {
        yield 'no excludes' => [[], '/project/src/A.php', false];
        yield 'absolute directory' => [['/project/src/Legacy'], '/project/src/Legacy/A.php', true];
        yield 'directory boundary' => [['/project/src/Legacy'], '/project/src/LegacyFree/A.php', false];
        yield 'directory with trailing slash' => [['/project/src/Legacy/'], '/project/src/Legacy/A.php', true];
        yield 'exact file' => [['/project/src/A.php'], '/project/src/A.php', true];
        yield 'relative resolved against base directory' => [['src/Legacy'], '/project/src/Legacy/A.php', true];
        yield 'relative with dot segments' => [['./src/../src/Legacy'], '/project/src/Legacy/A.php', true];
        yield 'fnmatch pattern' => [['*/Generated/*'], '/project/src/Generated/A.php', true];
        yield 'fnmatch pattern matches deeply nested path' => [['*/Generated/*'], '/project/src/Domain/Generated/Sub/A.php', true];
        yield 'fnmatch pattern miss' => [['*/Generated/*'], '/project/src/A.php', false];
        yield 'fnmatch star matches direct child without FNM_PATHNAME' => [['src/Legacy/*'], '/project/src/Legacy/A.php', true];
        yield 'fnmatch star crosses directory separator' => [['src/Legacy/*'], '/project/src/Legacy/Sub/B.php', true];
        yield 'fnmatch star keeps slash prefix boundary' => [['src/Legacy/*'], '/project/src/LegacyFree/A.php', false];
        yield 'fnmatch extension glob crosses subdirectories' => [['src/Legacy/*.php'], '/project/src/Legacy/Sub/B.php', true];
        yield 'fnmatch extension glob misses non-matching suffix' => [['src/Legacy/*.php'], '/project/src/Legacy/Sub/B.inc', false];
        yield 'fnmatch question mark matches single char' => [['src/V?/A.php'], '/project/src/V1/A.php', true];
        yield 'fnmatch question mark does not match two chars' => [['src/V?/A.php'], '/project/src/V10/A.php', false];
        yield 'leading double slash in file is collapsed like FileHelper' => [['/project/src/Legacy'], '//project/src/Legacy/A.php', true];
        yield 'leading double slash in exclude is collapsed like FileHelper' => [['//project/src/Legacy'], '/project/src/Legacy/A.php', true];
        yield 'windows unc paths remain symmetric' => [['\\\\server\\share\\src\\Legacy'], '\\\\server\\share\\src\\Legacy\\A.php', true];
        yield 'windows separators normalized' => [['C:\\project\\src\\Legacy'], 'C:\\project\\src\\Legacy\\A.php', true];
    }

    /**
     * @param list<string> $excludePaths
     */
    #[DataProvider('pathCases')]
    public function testPathExclusion(array $excludePaths, string $file, bool $expected): void
    {
        $filter = new ScopeFilter([], [], $excludePaths, '/project');

        self::assertSame($expected, $filter->isPathExcluded($file));
    }

    public function testExcludedPathWinsOverIncludedNamespace(): void
    {
        $filter = new ScopeFilter(['App\\Domain'], [], ['/project/src/Domain/Legacy'], '/project');

        self::assertTrue($filter->isInScope('App\\Domain', '/project/src/Domain/Order.php'));
        self::assertFalse($filter->isInScope('App\\Domain', '/project/src/Domain/Legacy/Order.php'));
        self::assertFalse($filter->isInScope('App\\DomainExtra', '/project/src/DomainExtra/Order.php'));
    }
}
