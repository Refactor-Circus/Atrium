<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * The dashboard to open, as `show` sends it: the user's own default, else
 * the first global one, else the first they may view (see
 * DashboardManager::current()).
 *
 * A user with none gets a 404: reading never creates a dashboard. The
 * client creates the first one with `atrium.dashboards.store`.
 */
final class ShowDefaultDashboardRequest extends Request
{
    public function authorize(): bool
    {
        return $this->allows('viewAny', DashboardModel::class);
    }

    public function persist(): JsonResponse
    {
        $manager = app(DashboardManager::class);

        $dashboard = $manager->current($this)
            ?? throw (new ModelNotFoundException)->setModel(DashboardModel::class);

        return $manager->resource($dashboard, $this)->response($this);
    }
}
