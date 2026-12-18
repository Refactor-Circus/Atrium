<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\AtriumServiceProvider;

/**
 * Atrium only publishes its migrations: the host publishes them with the
 * `atrium-migrations` tag and runs them as its own. The suite runs them from
 * TestCase::defineDatabaseMigrations().
 */
function atriumMigrationsPath(): string
{
    return (string) realpath(dirname(__DIR__, 2).'/database/migrations');
}

it('does not register its migrations with the migrator', function (): void {
    // A migrator of its own, so the paths the suite loads are not on it.
    $migrator = new Migrator(
        app('migration.repository'),
        app('db'),
        app(Filesystem::class),
        app('events'),
    );
    app()->instance('migrator', $migrator);

    (new AtriumServiceProvider(app()))->boot();

    $paths = array_map(fn (string $path): string|false => realpath($path), $migrator->paths());

    expect($paths)->not->toContain(atriumMigrationsPath());
});

it('publishes its migrations under the atrium-migrations tag', function (): void {
    $published = ServiceProvider::pathsToPublish(AtriumServiceProvider::class, 'atrium-migrations');

    expect(array_map(fn (string $path): string|false => realpath($path), array_keys($published)))->toBe([atriumMigrationsPath()])
        ->and(array_values($published))->toBe([database_path('migrations')])
        ->and(ServiceProvider::pathsToPublish(AtriumServiceProvider::class, 'atrium'))->toHaveKey(array_key_first($published));
});

it('copies every migration into the host when published', function (): void {
    // Into a folder of the test's own: the skeleton's database/migrations is
    // shared with the parallel workers' `migrate`.
    $target = sys_get_temp_dir().'/atrium-migrations-'.Str::random(8);
    $groups = ServiceProvider::$publishGroups['atrium-migrations'];
    $source = (string) array_key_first($groups);
    ServiceProvider::$publishGroups['atrium-migrations'] = [$source => $target];

    try {
        $this->artisan('vendor:publish', ['--tag' => 'atrium-migrations'])->assertSuccessful();

        // Publishing re-dates each file; the name after the date stays.
        $names = fn (string $folder): array => array_map(
            fn (string $file): string => (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file)),
            glob($folder.'/*.php') ?: [],
        );

        expect($names($target))->toEqualCanonicalizing($names(atriumMigrationsPath()))
            ->and($names($target))->toHaveCount(4);
    } finally {
        ServiceProvider::$publishGroups['atrium-migrations'] = $groups;
        (new Filesystem)->deleteDirectory($target);
    }
});
