<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Support\Tables;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The v2.1 sharing migration (AC 14), as the migrator loads it.
 */
function sharingMigration(): Migration
{
    return require __DIR__.'/../../../database/migrations/2026_12_03_000000_add_atrium_dashboard_sharing.php';
}

/**
 * A v2 dashboard row with its placements, written straight to the tables as
 * v2 left them.
 *
 * @param  array<string, mixed>  $attributes
 */
function sharingV2Dashboard(string $name, array $attributes = [], int $placements = 1): int
{
    $id = DB::table(Tables::name('dashboards'))->insertGetId([
        'name' => $name,
        'slug' => Str::slug($name),
        'owner_type' => 'App\\Models\\User',
        'owner_id' => 1,
        'is_shared' => false,
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);

    for ($sort = 0; $sort < $placements; $sort++) {
        DB::table(Tables::name('dashboard_widgets'))->insert([
            'uuid' => (string) Str::uuid7(),
            'dashboard_id' => $id,
            'widget_key' => 'app.orders',
            'sort' => $sort,
        ]);
    }

    return $id;
}

it('says nothing when there is nothing to delete and no output is set', function (): void {
    $migration = sharingMigration();
    $migration->down();

    sharingV2Dashboard('Mine');

    // No output set and nothing deleted: nothing reaches the console.
    $migration->up();

    expect(DB::table(Tables::name('dashboards'))->count())->toBe(1);
});

it('creates the shares table, adds is_global and a dashboard uuid, and drops is_shared and slug', function (): void {
    $dashboards = Tables::name('dashboards');
    $shares = Tables::name('dashboard_shares');

    expect(Schema::hasTable($shares))->toBeTrue()
        ->and(Schema::getColumnListing($shares))->toEqualCanonicalizing([
            'id', 'uuid', 'dashboard_id', 'audience_type', 'audience_id', 'permission', 'label', 'created_at', 'updated_at',
        ])
        ->and(Schema::hasColumn($dashboards, 'is_global'))->toBeTrue()
        ->and(Schema::hasColumn($dashboards, 'uuid'))->toBeTrue()
        ->and(Schema::hasColumn($dashboards, 'is_shared'))->toBeFalse()
        ->and(Schema::hasColumn($dashboards, 'slug'))->toBeFalse();

    // audience_id is a string, so uuid and ulid keys fit.
    $columns = collect(Schema::getColumns($shares))->keyBy('name');

    expect($columns['audience_id']['type_name'])->toBeIn(['varchar', 'string', 'text'])
        ->and($columns['label']['nullable'])->toBeFalse();

    $indexes = collect(Schema::getIndexes($shares));

    expect($indexes->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['dashboard_id', 'audience_type', 'audience_id']))->toBeTrue()
        ->and($indexes->contains(fn (array $index): bool => ! $index['unique'] && $index['columns'] === ['audience_type', 'audience_id']))->toBeTrue()
        ->and($indexes->contains(fn (array $index): bool => $index['unique'] && $index['columns'] === ['uuid']))->toBeTrue();
});

it('deletes every shared and every ownerless dashboard with its placements, and keeps the rest', function (): void {
    $migration = sharingMigration();
    $migration->down();

    $kept = sharingV2Dashboard('Mine', placements: 2);
    $shared = sharingV2Dashboard('Company', ['is_shared' => true], placements: 3);
    $sharedAndOwned = sharingV2Dashboard('Shared mine', ['is_shared' => true]);
    $ownerless = sharingV2Dashboard('Orphan', ['owner_type' => null, 'owner_id' => null], placements: 2);

    $migration->output = $output = new BufferedOutput;
    $migration->up();

    $dashboards = DB::table(Tables::name('dashboards'));
    $widgets = DB::table(Tables::name('dashboard_widgets'));

    expect($dashboards->pluck('id')->all())->toBe([$kept])
        ->and($widgets->pluck('dashboard_id')->unique()->values()->all())->toBe([$kept])
        ->and($widgets->count())->toBe(2)
        ->and(DB::table(Tables::name('dashboards'))->where('id', $kept)->value('is_global'))->toEqual(0)
        ->and(Str::isUuid((string) DB::table(Tables::name('dashboards'))->where('id', $kept)->value('uuid')))->toBeTrue()
        ->and(DB::table(Tables::name('dashboard_widgets'))->whereIn('dashboard_id', [$shared, $sharedAndOwned, $ownerless])->count())->toBe(0);

    expect($output->fetch())->toContain('3');
});

it('deletes an ownerless, unshared row with its placements', function (): void {
    $migration = sharingMigration();
    $migration->down();

    $ownerless = sharingV2Dashboard('Nobody\'s', ['owner_type' => null, 'owner_id' => null], placements: 4);

    $migration->output = $output = new BufferedOutput;
    $migration->up();

    expect(DB::table(Tables::name('dashboards'))->where('id', $ownerless)->exists())->toBeFalse()
        ->and(DB::table(Tables::name('dashboard_widgets'))->where('dashboard_id', $ownerless)->count())->toBe(0)
        ->and($output->fetch())->toContain('Deleted 1 shared or ownerless dashboard');
});

it('runs its steps in order: schema first, then the deletes in a transaction, placements before dashboards, then the drops', function (): void {
    $migration = sharingMigration();
    $migration->down();

    sharingV2Dashboard('Company', ['is_shared' => true]);

    // Only the migration's statements are counted, never Keen's audit
    // entries (v3 D-003).
    config(['atrium.audit.enabled' => false]);

    $statements = [];

    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    $migration->output = new BufferedOutput;
    $migration->up();

    $first = function (string $needle) use ($statements): int {
        foreach ($statements as $index => $sql) {
            if (str_contains($sql, $needle)) {
                return $index;
            }
        }

        return -1;
    };

    $dashboards = Tables::name('dashboards');
    $widgets = Tables::name('dashboard_widgets');
    $shares = Tables::name('dashboard_shares');

    $createShares = $first('create table "'.$shares.'"');
    $addGlobal = $first('add column "is_global"');
    $deletePlacements = $first('delete from "'.$widgets.'"');
    $deleteDashboards = $first('delete from "'.$dashboards.'"');
    $dropShared = $first('drop column "is_shared"');
    $dropSlug = $first('drop column "slug"');

    expect([$createShares, $addGlobal, $deletePlacements, $deleteDashboards, $dropShared, $dropSlug])->not->toContain(-1)
        ->and($createShares)->toBeLessThan($deletePlacements)
        ->and($addGlobal)->toBeLessThan($deletePlacements)
        ->and($deletePlacements)->toBeLessThan($deleteDashboards)
        ->and($deleteDashboards)->toBeLessThan($dropShared)
        ->and($deleteDashboards)->toBeLessThan($dropSlug);
});

it('gives every kept dashboard a distinct uuid and makes it unique', function (): void {
    $migration = sharingMigration();
    $migration->down();

    $first = sharingV2Dashboard('First');
    sharingV2Dashboard('Second');

    $migration->output = new BufferedOutput;
    $migration->up();

    $uuids = DB::table(Tables::name('dashboards'))->pluck('uuid');

    expect($uuids->unique())->toHaveCount(2);

    expect(fn () => DB::table(Tables::name('dashboards'))->where('id', $first)->update(['uuid' => $uuids->last()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuses a second share of a dashboard with the same audience', function (): void {
    $dashboard = sharingV2DashboardAfterUp();

    $share = fn (): bool => DB::table(Tables::name('dashboard_shares'))->insert([
        'uuid' => (string) Str::uuid7(),
        'dashboard_id' => $dashboard,
        'audience_type' => 'user',
        'audience_id' => '7',
        'permission' => 'view',
        'label' => 'Bob',
    ]);

    $share();

    expect($share)->toThrow(UniqueConstraintViolationException::class);
});

it('deletes the shares of a deleted dashboard through the foreign key', function (): void {
    $dashboard = sharingV2DashboardAfterUp();

    DB::table(Tables::name('dashboard_shares'))->insert([
        'uuid' => (string) Str::uuid7(),
        'dashboard_id' => $dashboard,
        'audience_type' => 'user',
        'audience_id' => '7',
        'permission' => 'view',
        'label' => 'Bob',
    ]);

    DB::table(Tables::name('dashboards'))->where('id', $dashboard)->delete();

    expect(DB::table(Tables::name('dashboard_shares'))->count())->toBe(0);
});

it('restores the v2 columns on the way down, without the deleted rows', function (): void {
    $migration = sharingMigration();
    $migration->down();

    $dashboards = Tables::name('dashboards');

    expect(Schema::hasTable(Tables::name('dashboard_shares')))->toBeFalse()
        ->and(Schema::hasColumn($dashboards, 'is_global'))->toBeFalse()
        ->and(Schema::hasColumn($dashboards, 'uuid'))->toBeFalse()
        ->and(Schema::hasColumn($dashboards, 'is_shared'))->toBeTrue()
        ->and(Schema::hasColumn($dashboards, 'slug'))->toBeTrue();

    // is_shared defaults to false and slug is nullable.
    $id = DB::table($dashboards)->insertGetId(['name' => 'Back']);
    $row = DB::table($dashboards)->where('id', $id)->first();

    expect($row?->is_shared)->toEqual(0)
        ->and($row?->slug)->toBeNull();
});

it('runs again after being rolled back', function (): void {
    $migration = sharingMigration();
    $migration->output = new BufferedOutput;

    $migration->down();
    $migration->up();
    $migration->down();
    $migration->up();

    expect(Schema::hasTable(Tables::name('dashboard_shares')))->toBeTrue()
        ->and(Schema::hasColumn(Tables::name('dashboards'), 'slug'))->toBeFalse();
});

/**
 * A v2 dashboard migrated up: its id.
 */
function sharingV2DashboardAfterUp(): int
{
    $migration = sharingMigration();
    $migration->down();

    $id = sharingV2Dashboard('Mine');

    $migration->output = new BufferedOutput;
    $migration->up();

    return $id;
}
