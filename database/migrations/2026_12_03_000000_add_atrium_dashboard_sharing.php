<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Support\Tables;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Atrium 2.1: audience-based sharing and global dashboards replace `is_shared`,
 * and dashboards are named by `uuid` instead of `slug` (D-005, D-006).
 *
 * The steps run in an order that limits what a failure leaves behind, since
 * DDL is not transactional on MySQL:
 *
 * 1. Create the shares table, add `is_global` (false for every row, so no
 *    row is treated as global) and a backfilled, unique dashboard `uuid`.
 * 2. In one transaction, delete the placements of every shared or ownerless
 *    dashboard, then those dashboards. The placements go explicitly, not
 *    through the foreign key's cascade. The count is written to the output.
 * 3. Drop `is_shared` and `slug`.
 *
 * The deleted rows are not restored by `down()`: back up or clone them first.
 */
return new class extends Migration
{
    /**
     * How many dashboards the uuid backfill reads at a time.
     */
    public const int CHUNK = 500;

    /**
     * Where the deleted count is written. Unset, it goes to the console when
     * something was deleted, and nowhere otherwise.
     */
    public ?OutputInterface $output = null;

    public function up(): void
    {
        $dashboards = Tables::name('dashboards');
        $widgets = Tables::name('dashboard_widgets');
        $shares = Tables::name('dashboard_shares');

        Schema::create($shares, function (Blueprint $table) use ($dashboards, $shares): void {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->foreignId('dashboard_id')
                ->constrained($dashboards)
                ->cascadeOnDelete();

            // The audience by its `atrium.audiences.types` alias and its key as
            // a string, so integer, uuid and ulid keys all fit.
            $table->string('audience_type', 100);
            $table->string('audience_id', 100);

            $table->string('permission', 20);
            $table->string('label');
            $table->timestamps();

            $table->unique(['dashboard_id', 'audience_type', 'audience_id'], $shares.'_audience_unique');
            $table->index(['audience_type', 'audience_id'], $shares.'_audience_index');
        });

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->boolean('is_global')->default(false);
            $table->uuid('uuid')->nullable()->after('id');
        });

        DB::table($dashboards)->whereNull('uuid')->orderBy('id')->chunkById(self::CHUNK, function (Collection $rows) use ($dashboards): void {
            foreach ($rows as $row) {
                DB::table($dashboards)->where('id', $row->id)->update(['uuid' => (string) Str::uuid7()]);
            }
        });

        // The column stays nullable: making it required would rebuild the
        // table on SQLite, and the rebuild cascades into the placements.
        // The model always generates one.
        Schema::table($dashboards, function (Blueprint $table): void {
            $table->unique('uuid');
        });

        $deleted = DB::transaction(function () use ($dashboards, $widgets): int {
            $doomed = fn (Builder $query): Builder => $query
                ->where('is_shared', true)
                ->orWhereNull('owner_type')
                ->orWhereNull('owner_id');

            DB::table($widgets)
                ->whereIn('dashboard_id', DB::table($dashboards)->select('id')->where($doomed))
                ->delete();

            return DB::table($dashboards)->where($doomed)->delete();
        });

        $this->report($deleted);

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->dropIndex(['slug']);
        });

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->dropColumn('is_shared');
        });

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->dropColumn('slug');
        });
    }

    public function down(): void
    {
        $dashboards = Tables::name('dashboards');

        Schema::dropIfExists(Tables::name('dashboard_shares'));

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->dropUnique(['uuid']);
        });

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->dropColumn(['uuid', 'is_global']);
        });

        Schema::table($dashboards, function (Blueprint $table): void {
            $table->string('slug')->nullable()->index();
            $table->boolean('is_shared')->default(false);
        });
    }

    /**
     * Say how many dashboards the upgrade deleted.
     */
    private function report(int $deleted): void
    {
        $output = $this->output ?? ($deleted > 0 && app()->runningInConsole() ? new ConsoleOutput : null);

        $output?->writeln(sprintf(
            'Deleted %d shared or ownerless dashboard%s, with their placements (Atrium 2.1 removed is_shared).',
            $deleted,
            $deleted === 1 ? '' : 's',
        ));
    }
};
