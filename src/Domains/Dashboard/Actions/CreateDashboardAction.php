<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CreateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCreatedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCreatingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCreatingFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class CreateDashboardAction extends Action
{
    /**
     * Create a dashboard owned by the given owner, or a global one with no
     * owner.
     *
     * @throws ValidationException keyed `is_global`, for a dashboard neither global nor owned
     */
    protected function handle(CreateDashboardData $data, ?Model $owner = null): DashboardModel
    {
        DashboardCreatingActionEvent::dispatch($data, $owner);

        try {
            $dashboard = $this->perform($data, $owner);
        } catch (Throwable $exception) {
            DashboardCreatingFailedActionEvent::dispatch($exception, $data, $owner);

            throw $exception;
        }

        DashboardCreatedActionEvent::dispatch($dashboard);

        return $dashboard;
    }

    private function perform(CreateDashboardData $data, ?Model $owner): DashboardModel
    {
        return Tables::db()->transaction(function () use ($data, $owner): DashboardModel {
            return DashboardModel::query()->create([
                'name' => $data->name,
                'is_global' => $data->isGlobal,
                ...$this->ownerAttributes($data, $owner),
            ]);
        });
    }

    /**
     * No owner for a global dashboard; the given owner for any other.
     *
     * @return array{owner_type: string|null, owner_id: mixed}
     *
     * @throws ValidationException keyed `is_global`, for a dashboard neither global nor owned
     */
    private function ownerAttributes(CreateDashboardData $data, ?Model $owner): array
    {
        if ($data->isGlobal) {
            return ['owner_type' => null, 'owner_id' => null];
        }

        if ($owner === null) {
            throw ValidationException::withMessages([
                'is_global' => 'A dashboard needs an owner unless it is global.',
            ]);
        }

        return ['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()];
    }
}
