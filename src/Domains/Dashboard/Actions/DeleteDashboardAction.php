<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardDeletedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardDeletingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;

class DeleteDashboardAction extends Action
{
    protected function handle(DashboardModel $dashboard): void
    {
        DashboardDeletingActionEvent::dispatch($dashboard);

        $this->perform($dashboard);

        DashboardDeletedActionEvent::dispatch($dashboard);
    }

    private function perform(DashboardModel $dashboard): void
    {
        Tables::db()->transaction(function () use ($dashboard): void {
            $dashboard->delete();
        });
    }
}
