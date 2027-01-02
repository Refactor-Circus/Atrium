<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CloneDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardClonedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCloningActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCloningFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class CloneDashboardAction extends Action
{
    /**
     * What a copy's default name ends with.
     */
    private const string SUFFIX = ' (copy)';

    /**
     * Copy a dashboard for the actor.
     *
     * The copy is the actor's own, neither global nor their default, with a
     * new uuid and version 1, named as given or `"{name} (copy)"`. Every
     * placement is copied with its settings, under a new uuid; placements of
     * widgets no longer installed are copied unchanged (v2 D-006). Shares are
     * not copied. It all runs in one transaction: a placement that fails to
     * copy leaves no copy behind.
     *
     * @throws ValidationException keyed `dashboard`, with no actor to own the copy
     */
    protected function handle(DashboardModel $dashboard, CloneDashboardData $data, ?Model $actor = null): DashboardModel
    {
        DashboardCloningActionEvent::dispatch($dashboard, $data, $actor);

        try {
            $copy = $this->perform($dashboard, $data, $actor);
        } catch (Throwable $exception) {
            DashboardCloningFailedActionEvent::dispatch($exception, $dashboard, $data, $actor);

            throw $exception;
        }

        DashboardClonedActionEvent::dispatch($copy, $dashboard);

        return $copy;
    }

    private function perform(DashboardModel $dashboard, CloneDashboardData $data, ?Model $actor): DashboardModel
    {
        $copy = Tables::db()->transaction(function () use ($dashboard, $data, $actor): DashboardModel {
            if ($actor === null) {
                throw ValidationException::withMessages([
                    'dashboard' => 'A copy needs an owner: pass the actor.',
                ]);
            }

            $copy = DashboardModel::query()->create([
                'name' => $data->name ?? self::defaultName($dashboard->name),
                'owner_type' => $actor->getMorphClass(),
                'owner_id' => $actor->getKey(),
                'is_global' => false,
                'is_default' => false,
                'version' => 1,
            ]);

            $dashboard->widgets()->get()->each(function (DashboardWidgetModel $placement) use ($copy): void {
                $copy->widgets()->create([
                    'widget_key' => $placement->widget_key,
                    'grid_row' => $placement->grid_row,
                    'grid_column' => $placement->grid_column,
                    'grid_width' => $placement->grid_width,
                    'grid_height' => $placement->grid_height,
                    'settings' => $placement->settings,
                    'sort' => $placement->sort,
                ]);
            });

            return $copy;
        });

        return $copy->refresh();
    }

    /**
     * `"{name} (copy)"`, the name cut so the whole fits the name's max length.
     */
    private static function defaultName(string $name): string
    {
        $room = CloneDashboardData::NAME_MAX_LENGTH - mb_strlen(self::SUFFIX);

        return rtrim(mb_substr($name, 0, $room)).self::SUFFIX;
    }
}
