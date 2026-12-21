<?php

declare(strict_types=1);

/*
 * No package code (AC 45, D-090): Atrium's PHP never loads a suite package's
 * classes, models or actions. Its integrations are the packages' own
 * manifests (data), and each package's module calls its API. The ArchTest checks the imports; this test
 * also catches names written as strings, and the Composer requirements.
 * The exceptions are Keen in AtriumServiceProvider, which registers
 * Atrium's history rule and route (v3 D-002), and in AtriumServer, which
 * offers Keen's history tool (Keen 4).
 */

/**
 * The suite packages Atrium integrates, by namespace segment.
 */
const NO_PACKAGE_CODE_NAMESPACES = ['Almanac', 'BoxOffice', 'Callsheet', 'Cortex', 'Dromedary', 'Guardian', 'Heckler', 'Impex', 'Keen', 'PennantPlus', 'Polycart', 'Roster', 'Showroom', 'Tarmac'];

/**
 * The files that may name Keen: AtriumServiceProvider registers Atrium's
 * history rule and route with it (v3 D-002), AtriumServer its history tool
 * (Keen 4).
 */
const NO_PACKAGE_CODE_KEEN_FILES = ['src/AtriumServiceProvider.php', 'src/Domains/Mcp/AtriumServer.php'];

/**
 * Every PHP file under `src/` and `config/`.
 *
 * @return list<string>
 */
function noPackageCodeSourceFiles(): array
{
    $files = [];

    foreach (['src', 'config'] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../../'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    return $files;
}

it('names no suite package namespace anywhere in src, strings included', function (): void {
    // `RefactorCircus\Cortex`, with one backslash or an escaped two, in code,
    // strings or comments, in any case. AtriumServiceProvider and
    // AtriumServer may name Keen alone.
    $pattern = '/RefactorCircus\\\\{1,2}('.implode('|', NO_PACKAGE_CODE_NAMESPACES).')\b/i';
    $keenPattern = '/RefactorCircus\\\\{1,2}('.implode('|', array_diff(NO_PACKAGE_CODE_NAMESPACES, ['Keen'])).')\b/i';
    $found = [];

    foreach (noPackageCodeSourceFiles() as $file) {
        $exempt = array_any(NO_PACKAGE_CODE_KEEN_FILES, fn (string $keenFile): bool => str_ends_with(str_replace('\\', '/', $file), $keenFile));

        if (preg_match_all($exempt ? $keenPattern : $pattern, (string) file_get_contents($file), $matches) > 0) {
            $found[] = $file.': '.implode(', ', array_unique($matches[0]));
        }
    }

    expect(noPackageCodeSourceFiles())->not->toBeEmpty()
        ->and($found)->toBe([]);
});

it('lets AtriumServiceProvider and AtriumServer alone name Keen, for Atrium\'s history rule, route and tool', function (): void {
    $pattern = '/RefactorCircus\\\\{1,2}Keen\b/i';
    $root = str_replace('\\', '/', (string) realpath(__DIR__.'/../../..')).'/';

    $naming = array_values(array_map(
        fn (string $file): string => str_replace($root, '', str_replace('\\', '/', (string) realpath($file))),
        array_filter(noPackageCodeSourceFiles(), fn (string $file): bool => preg_match($pattern, (string) file_get_contents($file)) === 1),
    ));

    expect($naming)->toEqualCanonicalizing(NO_PACKAGE_CODE_KEEN_FILES);
});

it('would catch a package namespace written as a string', function (string $source): void {
    $pattern = '/RefactorCircus\\\\{1,2}('.implode('|', NO_PACKAGE_CODE_NAMESPACES).')\b/i';

    expect(preg_match($pattern, $source))->toBe(1);
})->with([
    'an import' => ['use RefactorCircus\\Roster\\Domains\\User\\Models\\UserModel;'],
    'a single-quoted string' => ["'RefactorCircus\\Impex\\Impex'"],
    'a double-quoted string' => ['"RefactorCircus\\\\Keen\\\\Keen"'],
    'PennantPlus' => ['RefactorCircus\\PennantPlus\\PennantPlus'],
    'Guardian' => ['use RefactorCircus\\Guardian\\Domains\\Roles\\Models\\RoleModel;'],
]);

it('lets Atrium\'s own integration namespaces through', function (): void {
    $pattern = '/RefactorCircus\\\\{1,2}('.implode('|', NO_PACKAGE_CODE_NAMESPACES).')\b/i';

    expect(preg_match($pattern, 'RefactorCircus\\Atrium\\Integrations\\Cortex\\CortexFeature'))->toBe(0)
        ->and(preg_match($pattern, 'RefactorCircus\\Keystone\\Cortex\\CortexIntegration'))->toBe(0);
});

it('requires only PHP, Laravel, Laravel MCP, Passport, Keystone and Keen', function (): void {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    // CI's matrix step runs `composer require orchestra/testbench --no-update`
    // without --dev, which moves the dev dependency into require.
    $required = array_values(array_diff(array_keys($composer['require']), ['orchestra/testbench']));

    // laravel/mcp and laravel/passport serve the MCP server and its OAuth
    // (v2.1 D-002, D-008); Keen serves Atrium's history (v3 D-002).
    expect($required)->toEqualCanonicalizing([
        'php',
        'laravel/framework',
        'laravel/mcp',
        'laravel/passport',
        'refactor-circus/keen',
        'refactor-circus/keystone',
    ])->and($composer['require']['refactor-circus/keystone'])->toBe('^4.0')
        ->and($composer['require']['refactor-circus/keen'])->toBe('^4.0')
        ->and($composer['require-dev'] ?? [])->not->toHaveKey('refactor-circus/cortex')
        ->and($composer['require'])->not->toHaveKey('refactor-circus/cortex')
        ->and($composer['extra']['branch-alias']['dev-main'])->toBe('4.0.x-dev');
});
