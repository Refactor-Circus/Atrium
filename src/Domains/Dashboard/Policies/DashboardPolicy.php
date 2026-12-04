<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Policies;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;

/**
 * Answers `$user->can(...)` for dashboards.
 *
 * A user may view a dashboard they own, a global one, or one shared with
 * any of their audiences. They may edit it (rename it, lay it out, change
 * its placements' settings) when they own it or a share of theirs gives
 * `edit`; the strongest of their shares wins. Only the owner deletes,
 * shares or unshares it.
 *
 * A global dashboard has no owner: everyone views it, and the ability
 * `atrium.abilities.manage_global_dashboards` names (default
 * `atrium.dashboards.manage-global`, D-019) stands in for ownership, to
 * edit, delete or share it alike. Until a role store or the Gate grants it
 * nobody has it.
 *
 * Personal dashboards need no ability beyond `atrium.view`, which the route
 * group checks: ownership and shares decide them.
 *
 * Point `atrium.policies` at your own class to replace this one.
 */
class DashboardPolicy extends Policy
{
    /**
     * Listings are already limited to the dashboards the user can see.
     */
    public function viewAny(Model $user): bool
    {
        return true;
    }

    public function create(Model $user): bool
    {
        return true;
    }

    public function view(Model $user, DashboardModel $dashboard): bool
    {
        return $this->sees($user, $dashboard);
    }

    public function update(Model $user, DashboardModel $dashboard): bool
    {
        if ($dashboard->is_global) {
            return $this->managesGlobal($user);
        }

        return $this->owns($user, $dashboard)
            || $this->sharedPermission($user, $dashboard)?->allows(SharePermission::Edit) === true;
    }

    public function delete(Model $user, DashboardModel $dashboard): bool
    {
        return $this->ownerOrManager($user, $dashboard);
    }

    /**
     * Sharing, changing a share and unsharing are the owner's alone.
     */
    public function share(Model $user, DashboardModel $dashboard): bool
    {
        return $this->ownerOrManager($user, $dashboard);
    }

    /**
     * A copy is a new dashboard of the user's own, made from one they can see.
     */
    public function clone(Model $user, DashboardModel $dashboard): bool
    {
        return $this->sees($user, $dashboard) && $this->create($user);
    }

    /**
     * Whether the user may create, change or delete global dashboards, and
     * turn a dashboard global or back: the ability the config names.
     */
    public function manageGlobal(Model $user): bool
    {
        return $this->managesGlobal($user);
    }

    /**
     * Global, owned, or shared with any of the user's audiences.
     */
    private function sees(Model $user, DashboardModel $dashboard): bool
    {
        return $dashboard->is_global
            || $this->owns($user, $dashboard)
            || $this->sharedPermission($user, $dashboard) !== null;
    }

    private function ownerOrManager(Model $user, DashboardModel $dashboard): bool
    {
        return $dashboard->is_global ? $this->managesGlobal($user) : $this->owns($user, $dashboard);
    }
}
