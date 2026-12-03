<?php

declare(strict_types=1);

/*
 * `dist/build.json` keeps the v2 shape on the Nuxt build (AC 3, v2 D-082):
 * the app's entry script and stylesheets, and the file of each of the eight
 * shared specifiers, which the page's import map points modules at. Each is
 * an entry of the Nuxt client build with its exports preserved: a module
 * built against the SDK imports by name what v2 exported, which a committed
 * snapshot of the v2.0.0 build holds (`tests/Fixtures/v2-entry/exports.json`).
 */

/** The shared specifiers of v2 D-082, in the order the import map lists them. */
const SHARED_SPECIFIERS = ['vue', 'vue-router', 'pinia', 'vue-i18n', '@vueuse/core', 'openapi-fetch', '@refactor-circus/atrium', '@refactor-circus/atrium/ui'];

function distDirectory(): string
{
    return dirname(__DIR__, 3).'/dist';
}

/**
 * The committed `dist/build.json`.
 *
 * @return array{key: string, shared_api: string, hash: string, entry: array{script: string, styles: list<string>}, imports: array<string, string>}
 */
function distBuild(): array
{
    /** @var array{key: string, shared_api: string, hash: string, entry: array{script: string, styles: list<string>}, imports: array<string, string>} */
    return json_decode((string) file_get_contents(distDirectory().'/build.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The v2.0.0 build's export names, per shared specifier.
 *
 * @return array<string, list<string>>
 */
function v2Exports(): array
{
    /** @var array<string, list<string>> */
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/v2-entry/exports.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The names an ES module built by Rollup exports, read from its source: its
 * `export { a as b }` lists (re-exports `from` another file included), its
 * declarations, and the names of every `export * from` file it points at.
 *
 * @return list<string>
 */
function esmExports(string $file): array
{
    $source = (string) file_get_contents($file);
    $names = [];

    preg_match_all('/(?:^|[;}\n])\s*export\s*\{([^{}]*)\}/', $source, $lists);

    foreach ($lists[1] as $list) {
        foreach (explode(',', $list) as $part) {
            $parts = preg_split('/\s+as\s+/', trim($part)) ?: [];
            $name = trim((string) end($parts), " \t\n\"'");

            if ($name !== '') {
                $names[] = $name;
            }
        }
    }

    preg_match_all('/(?:^|[;}\n])\s*export\s+(?:async\s+)?(?:function\*?|const|let|var|class)\s+([\w$]+)/', $source, $declarations);
    preg_match_all('/(?:^|[;}\n])\s*export\s*\*\s*from\s*["\']([^"\']+)["\']/', $source, $stars);

    foreach ($stars[1] as $target) {
        $names = [...$names, ...array_diff(esmExports(dirname($file).'/'.$target), ['default'])];
    }

    if (preg_match('/(?:^|[;}\n])\s*export\s+default\b/', $source) === 1) {
        $names[] = 'default';
    }

    $names = array_values(array_unique([...$names, ...$declarations[1]]));
    sort($names, SORT_STRING);

    return $names;
}

it('holds a v2 snapshot of every shared specifier\'s exports', function (): void {
    expect(array_keys(v2Exports()))->toBe(SHARED_SPECIFIERS)
        ->and(array_filter(v2Exports(), fn (array $names): bool => $names === []))->toBe([]);
});

it('keeps the v2 shape: the entry script and stylesheets, and exactly the eight shared specifiers', function (): void {
    $build = distBuild();

    expect($build['key'])->toBe('atrium')
        ->and($build['shared_api'])->toBe('2.0')
        ->and($build['entry']['script'])->toBeString()->not->toBe('')
        ->and($build['entry']['styles'])->toBeArray()->not->toBe([])
        ->and(array_keys($build['imports']))->toBe(SHARED_SPECIFIERS);
});

it('ships every file build.json names', function (): void {
    $build = distBuild();
    $files = [$build['entry']['script'], ...$build['entry']['styles'], ...array_values($build['imports'])];

    expect(array_filter($files, fn (string $file): bool => ! is_file(distDirectory().'/'.$file)))->toBe([]);
});

it('names every file it lists by its content, so an asset URL changes with the file', function (): void {
    $build = distBuild();
    $files = [$build['entry']['script'], ...$build['entry']['styles'], ...array_values($build['imports'])];

    expect(array_filter($files, fn (string $file): bool => preg_match('#^_nuxt/(?:[\w-]+\.)?[\w-]{8}\.(?:js|css)$#', $file) !== 1))->toBe([]);
});

it('exports from each shared specifier\'s file every name v2 exported', function (string $specifier): void {
    $file = distBuild()['imports'][$specifier];

    expect(array_values(array_diff(v2Exports()[$specifier], esmExports(distDirectory().'/'.$file))))->toBe([], "{$specifier} ({$file}) lost v2 exports");
})->with(SHARED_SPECIFIERS);

it('holds the v2.0.0 entry script as the size baseline, unchanged', function (): void {
    /** @var array{file: string, bytes: int, sha256: string, max_ratio: float|int} $baseline */
    $baseline = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/v2-entry/baseline.json'), true, flags: JSON_THROW_ON_ERROR);
    $file = dirname(__DIR__, 2).'/Fixtures/v2-entry/'.$baseline['file'];

    expect(filesize($file))->toBe($baseline['bytes'])
        ->and(hash_file('sha256', $file))->toBe($baseline['sha256'])
        ->and($baseline['max_ratio'])->toEqual(1.5);
});

it('keeps the entry script within 1.5x the v2.0.0 entry\'s gzip size (D-013)', function (): void {
    /** @var array{file: string, max_ratio: float|int} $baseline */
    $baseline = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/v2-entry/baseline.json'), true, flags: JSON_THROW_ON_ERROR);
    $gzip = fn (string $file): int => strlen((string) gzencode((string) file_get_contents($file), 9));

    $limit = $gzip(dirname(__DIR__, 2).'/Fixtures/v2-entry/'.$baseline['file']) * $baseline['max_ratio'];
    $entry = $gzip(distDirectory().'/'.distBuild()['entry']['script']);

    expect($entry)->toBeLessThanOrEqual((int) floor($limit), "The entry script is {$entry} bytes gzipped, over the {$limit}-byte budget.");
});

it('reads the exports of a Rollup chunk: lists, re-exports, declarations and default', function (): void {
    $directory = sys_get_temp_dir().'/atrium-esm-'.bin2hex(random_bytes(4));
    mkdir($directory);
    file_put_contents($directory.'/inner.js', 'const a=1;export{a as inner,a as default};');
    file_put_contents($directory.'/outer.js', "import{x}from\"./x.js\";export*from\"./inner.js\";export const made=1;\nexport{x as y,z}from\"./z.js\";export default 2;");

    try {
        expect(esmExports($directory.'/outer.js'))->toBe(['default', 'inner', 'made', 'y', 'z']);
    } finally {
        array_map(unlink(...), [$directory.'/inner.js', $directory.'/outer.js']);
        rmdir($directory);
    }
});
