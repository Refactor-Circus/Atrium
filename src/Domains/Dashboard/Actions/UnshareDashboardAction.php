<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUnsharedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUnsharingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUnsharingFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class UnshareDashboardAction extends Action
{
    /**
     * Remove one share: its audience no longer sees the dashboard through
     * it (it may still through another share, or as its owner).
     */
    protected function handle(DashboardShareModel $share): void
    {
        DashboardUnsharingActionEvent::dispatch($share);

        try {
            $this->perform($share);
        } catch (Throwable $exception) {
            DashboardUnsharingFailedActionEvent::dispatch($exception, $share);

            throw $exception;
        }

        DashboardUnsharedActionEvent::dispatch($share);
    }

    private function perform(DashboardShareModel $share): void
    {
        Tables::db()->transaction(function () use ($share): void {
            $share->delete();
        });
    }
}
