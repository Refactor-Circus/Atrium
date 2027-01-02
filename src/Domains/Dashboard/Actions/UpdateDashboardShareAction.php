<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardShareData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareUpdatedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareUpdatingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareUpdatingFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class UpdateDashboardShareAction extends Action
{
    /**
     * Change one share's permission, its label, or both. The fields the data
     * leaves out are kept.
     */
    protected function handle(DashboardShareModel $share, UpdateDashboardShareData $data): DashboardShareModel
    {
        DashboardShareUpdatingActionEvent::dispatch($share, $data);

        try {
            $result = $this->perform($share, $data);
        } catch (Throwable $exception) {
            DashboardShareUpdatingFailedActionEvent::dispatch($exception, $share, $data);

            throw $exception;
        }

        DashboardShareUpdatedActionEvent::dispatch($result);

        return $result;
    }

    private function perform(DashboardShareModel $share, UpdateDashboardShareData $data): DashboardShareModel
    {
        Tables::db()->transaction(function () use ($share, $data): void {
            // Only the fields given: `toArray()` leaves out what is Missing.
            $share->update($data->toArray());
        });

        return $share->refresh();
    }
}
