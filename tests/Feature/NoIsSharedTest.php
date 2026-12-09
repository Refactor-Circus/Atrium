<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * No `is_shared` left (AC 15): v2.1 replaced the all-or-nothing flag with
 * audience shares and global dashboards, so nothing Atrium ships still names
 * it: not the PHP (`src/`, `config/`), the SDK's sources, the Nuxt app, the
 * README or `openapi.json`. The v2.1 migration (which drops the column) and this
 * test sit outside the searched paths, and so does the CHANGELOG, whose
 * upgrade guide has to name what was removed.
 */

/**
 * Every `path:line` under the given paths (files or folders, relative to the
 * package root) whose text contains the needle. Installed and generated
 * folders (`node_modules`, Nuxt's `.nuxt` and `.output`) are skipped: they
 * are not Atrium's sources.
 *
 * @param  list<string>  $paths
 * @return list<string>
 */
function isSharedMatches(string $root, array $paths, string $needle = 'is_shared'): array
{
    $skipped = ['node_modules', '.nuxt', '.output'];
    $matches = [];

    $scan = function (string $file) use ($root, $needle, &$matches): void {
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
            if (str_contains($line, $needle)) {
                $matches[] = str_replace('\\', '/', substr($file, strlen($root) + 1)).':'.($index + 1);
            }
        }
    };

    foreach ($paths as $path) {
        $absolute = $root.'/'.$path;

        if (is_file($absolute)) {
            $scan($absolute);

            continue;
        }

        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $file): bool => ! ($file->isDir() && in_array($file->getFilename(), $skipped, true)),
        ));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $scan($file->getPathname());
            }
        }
    }

    return $matches;
}

/** The paths AC 15 names. */
const NO_IS_SHARED_PATHS = ['src', 'config', 'ui/sdk/src', 'ui/app', 'README.md', 'openapi.json'];

it('searches paths that exist', function (string $path): void {
    expect(file_exists(dirname(__DIR__, 2).'/'.$path))->toBeTrue();
})->with(NO_IS_SHARED_PATHS);

it('finds is_shared nowhere Atrium ships it', function (): void {
    expect(isSharedMatches(dirname(__DIR__, 2), NO_IS_SHARED_PATHS))->toBe([]);
});

it('reports a match by file and line, outside the skipped folders', function (): void {
    $root = sys_get_temp_dir().'/atrium-no-is-shared-'.bin2hex(random_bytes(4));

    mkdir($root.'/src/nested', 0o777, true);
    mkdir($root.'/src/node_modules', 0o777, true);
    file_put_contents($root.'/src/nested/Model.php', "<?php\n\n\$casts = ['is_shared' => 'bool'];\n");
    file_put_contents($root.'/src/node_modules/vendor.js', "const is_shared = true\n");
    file_put_contents($root.'/README.md', "# Docs\n\nA dashboard has `is_shared`.\n");

    try {
        expect(isSharedMatches($root, ['src', 'README.md']))
            ->toBe(['src/nested/Model.php:3', 'README.md:3']);
    } finally {
        File::deleteDirectory($root);
    }
});
