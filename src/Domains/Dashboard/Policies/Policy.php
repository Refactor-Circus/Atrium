<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\Audiences;
use RefactorCircus\Atrium\Support\Authorization\AtriumAbilities;
use RefactorCircus\Atrium\Support\Authorization\Authorization;
use RefactorCircus\Keystone\Policies\Policy as BasePolicy;

/**
 * Shared checks for the bundled policies.
 *
 * Each policy is registered from `atrium.policies`, so an application swaps
 * one by pointing its model at another class there. A model that lives on
 * a dashboard follows whichever dashboard policy is registered through
 * `allowsOn()` (refactor-circus/keystone's Policy).
 */
abstract class Policy extends BasePolicy
{
    /**
     * Whether the user is the dashboard's owner.
     */
    protected function owns(Model $user, DashboardModel $dashboard): bool
    {
        return $dashboard->isOwnedBy($user);
    }

    /**
     * The strongest permission the user's shares of the dashboard give, or
     * null when none of their audiences has one. Uses the dashboard's loaded
     * shares when they are loaded, so a listing checks without a query each.
     */
    protected function sharedPermission(Model $user, DashboardModel $dashboard): ?SharePermission
    {
        $audiences = app(Audiences::class)->of($user);

        if ($audiences === []) {
            return null;
        }

        $shares = $dashboard->relationLoaded('shares')
            ? $dashboard->shares->filter(fn (DashboardShareModel $share): bool => $share->reaches($audiences))
            : $dashboard->shares()->forAudiences($audiences)->get();

        return SharePermission::strongest($shares->map(fn (DashboardShareModel $share): SharePermission => $share->permission));
    }

    /**
     * Whether the user may manage global dashboards: the ability named by
     * `atrium.abilities.manage_global_dashboards` (default
     * `atrium.dashboards.manage-global`), asked of the bound `Permissions`
     * and of the Gate when the app defines it there, or its earlier
     * name, the `manageAtriumGlobalDashboards` gate, when the app still defines that
     * (D-019). Granted nowhere, it denies. With
     * `atrium.authorization.enabled` off, every user has it (D-020).
     */
    protected function managesGlobal(Model $user): bool
    {
        if (! Authorization::enabled()) {
            return true;
        }

        $ability = app(Repository::class)->get('atrium.abilities.manage_global_dashboards');

        if (is_string($ability) && $ability !== '') {
            if ($this->allowsAbility($user instanceof Authenticatable ? $user : null, $ability) || (Gate::has($ability) && Gate::forUser($user)->allows($ability))) {
                return true;
            }
        }

        $legacy = AtriumAbilities::LEGACY_GATES[AtriumAbilities::MANAGE_GLOBAL_DASHBOARDS];

        return $ability !== $legacy && Gate::has($legacy) && Gate::forUser($user)->allows($legacy);
    }
}
