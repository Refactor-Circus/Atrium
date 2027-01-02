<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\Concerns\ClaimsDashboardVersion;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUpdatedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUpdatingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUpdatingFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class UpdateDashboardAction extends Action
{
    use ClaimsDashboardVersion;

    /**
     * Change a dashboard's name, default flag or global flag, moving its
     * version on after checking it against the one the change was made from.
     *
     * Making a dashboard global drops its owner, deletes its shares (each
     * firing its deleted events) and clears its default flag, all in one
     * transaction. Making it personal again gives it to the actor (D-001).
     *
     * @throws ValidationException with status 409, keyed `version`, when the dashboard changed since that version
     * @throws ValidationException keyed `is_default`, for a default flag on a global dashboard
     * @throws ValidationException keyed `is_default`, when an actor who is not the owner changes the default flag
     * @throws ValidationException keyed `is_global`, when a global dashboard is made personal with no actor to own it
     */
    protected function handle(DashboardModel $dashboard, UpdateDashboardData $data, ?Model $actor = null): DashboardModel
    {
        DashboardUpdatingActionEvent::dispatch($dashboard, $data);

        try {
            $result = $this->perform($dashboard, $data, $actor);
        } catch (Throwable $exception) {
            DashboardUpdatingFailedActionEvent::dispatch($exception, $dashboard, $data);

            throw $exception;
        }

        DashboardUpdatedActionEvent::dispatch($result);

        return $result;
    }

    private function perform(DashboardModel $dashboard, UpdateDashboardData $data, ?Model $actor): DashboardModel
    {
        Tables::db()->transaction(function () use ($dashboard, $data, $actor): void {
            $this->claimVersion($dashboard, $data->version);

            $global = is_bool($data->isGlobal) ? $data->isGlobal : $dashboard->is_global;

            if ($global && $data->isDefault === true) {
                throw ValidationException::withMessages([
                    'is_default' => 'A global dashboard cannot be a default: defaults are per owner.',
                ]);
            }

            if ($this->changesAnothersDefault($dashboard, $data, $actor, $global)) {
                throw ValidationException::withMessages([
                    'is_default' => 'Only the dashboard\'s owner can change its default flag: defaults are per owner.',
                ]);
            }

            if ($global !== $dashboard->is_global) {
                $global ? $this->makeGlobal($dashboard) : $this->makePersonal($dashboard, $actor);
            }

            // Only the fields given: `toArray()` leaves out what is Missing.
            // The version is checked, never written as given, and the global
            // flag was applied above with its side effects.
            $dashboard->update(Arr::except($data->toArray(), ['version', 'is_global']));
        });

        return $dashboard->refresh();
    }

    /**
     * Whether the actor, who is not the owner (an edit share, say), moves the
     * owner's default flag. Sending the flag it already has changes nothing,
     * and a dashboard turned global or personal is handled by that change:
     * global clears the flag, personal makes the actor the owner. With no
     * actor (a call from the host's own code) there is no one to refuse.
     */
    private function changesAnothersDefault(DashboardModel $dashboard, UpdateDashboardData $data, ?Model $actor, bool $global): bool
    {
        if (! is_bool($data->isDefault) || $data->isDefault === $dashboard->is_default) {
            return false;
        }

        if ($actor === null || $global !== $dashboard->is_global) {
            return false;
        }

        return ! $dashboard->isOwnedBy($actor);
    }

    /**
     * Shown to everyone: no owner, no shares (they would add nothing) and no
     * default flag (defaults are per owner).
     */
    private function makeGlobal(DashboardModel $dashboard): void
    {
        $dashboard->shares()->get()->each(fn (DashboardShareModel $share): ?bool => $share->delete());

        $dashboard->update([
            'is_global' => true,
            'owner_type' => null,
            'owner_id' => null,
            'is_default' => false,
        ]);
    }

    /**
     * Owned by the actor, who made it personal.
     *
     * @throws ValidationException keyed `is_global`, with no actor to own it
     */
    private function makePersonal(DashboardModel $dashboard, ?Model $actor): void
    {
        if ($actor === null) {
            throw ValidationException::withMessages([
                'is_global' => 'A dashboard made personal needs an owner: pass the actor.',
            ]);
        }

        $dashboard->update([
            'is_global' => false,
            'owner_type' => $actor->getMorphClass(),
            'owner_id' => $actor->getKey(),
        ]);
    }
}
