<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Concerns\ResolvesRouteDashboard;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;

/**
 * The `{share:uuid}` of a share route, found among the shares of the route's
 * `{dashboard:uuid}` (which is bound among the dashboards the user may view):
 * a share of another dashboard is not found, as one that does not exist.
 *
 * Atrium's controllers take only their request, so the route binds no share
 * model itself; the request looks it up once, for `authorize()` and
 * `persist()` alike.
 */
trait ResolvesRouteShare
{
    use ResolvesRouteDashboard;

    private ?DashboardShareModel $routeShare = null;

    /**
     * @throws ModelNotFoundException<DashboardShareModel> for a share the dashboard does not have
     */
    protected function share(): DashboardShareModel
    {
        if ($this->routeShare !== null) {
            return $this->routeShare;
        }

        $dashboard = $this->dashboard();
        $uuid = $this->route('share');

        $share = is_string($uuid) && Str::isUuid($uuid)
            ? $dashboard->shares()->where('uuid', $uuid)->first()
            : null;

        if (! $share instanceof DashboardShareModel) {
            throw (new ModelNotFoundException)->setModel(DashboardShareModel::class, [is_string($uuid) ? $uuid : '']);
        }

        // The policy asks about the share's dashboard: hand it the one bound.
        $share->setRelation('dashboard', $dashboard);

        return $this->routeShare = $share;
    }
}
