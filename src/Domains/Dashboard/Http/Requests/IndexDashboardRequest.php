<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * The dashboards the user may view, for the switcher: without their
 * placements, each with the user's `permission` on it.
 */
final class IndexDashboardRequest extends Request
{
    public function authorize(): bool
    {
        return $this->allows('viewAny', DashboardModel::class);
    }

    public function persist(): JsonResponse
    {
        $manager = app(DashboardManager::class);

        return $manager->collection($manager->visible($this), $this)->response($this);
    }
}
