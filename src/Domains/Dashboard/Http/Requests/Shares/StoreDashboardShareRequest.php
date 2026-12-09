<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\ShareDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\ShareDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Concerns\ResolvesRouteDashboard;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * Shares a dashboard with an audience: 201 with the new share, or 200 when
 * the dashboard was shared with that audience already and its one share
 * took the new permission and label (D-014).
 */
final class StoreDashboardShareRequest extends Request
{
    use ResolvesRouteDashboard;

    public function authorize(): bool
    {
        return $this->allows('create', DashboardShareModel::class, [$this->dashboard()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ShareDashboardData::rules();
    }

    public function persist(): JsonResponse
    {
        $share = app(ShareDashboardAction::class)->execute(
            $this->dashboard(),
            ShareDashboardData::fromValidated($this->validated()),
        );

        return DashboardShareResource::make($share)
            ->response($this)
            ->setStatusCode($share->wasRecentlyCreated ? 201 : 200);
    }
}
