<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Concerns\ResolvesRouteDashboard;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * A dashboard's shares, oldest first, for its owner's share dialog.
 */
final class IndexDashboardShareRequest extends Request
{
    use ResolvesRouteDashboard;

    public function authorize(): bool
    {
        return $this->allows('viewAny', DashboardShareModel::class, [$this->dashboard()]);
    }

    public function persist(): JsonResponse
    {
        $shares = $this->dashboard()->shares()->orderBy('id')->get();

        return DashboardShareResource::collection($shares)->response($this);
    }
}
