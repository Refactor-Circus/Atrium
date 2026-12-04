<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;

/**
 * A dashboard's shares are the owner's business: listing, adding, changing
 * and removing them all need `share` on the dashboard, through whichever
 * dashboard policy is registered. An edit share lets its audience change
 * the dashboard, never who it is shared with.
 */
class DashboardSharePolicy extends Policy
{
    public function viewAny(Model&Authenticatable $user, DashboardModel $dashboard): bool
    {
        return $this->allowsOn($user, 'share', $dashboard);
    }

    public function view(Model&Authenticatable $user, DashboardShareModel $share): bool
    {
        return $this->allowsOn($user, 'share', $share->dashboard);
    }

    public function create(Model&Authenticatable $user, DashboardModel $dashboard): bool
    {
        return $this->allowsOn($user, 'share', $dashboard);
    }

    public function update(Model&Authenticatable $user, DashboardShareModel $share): bool
    {
        return $this->allowsOn($user, 'share', $share->dashboard);
    }

    public function delete(Model&Authenticatable $user, DashboardShareModel $share): bool
    {
        return $this->allowsOn($user, 'share', $share->dashboard);
    }
}
