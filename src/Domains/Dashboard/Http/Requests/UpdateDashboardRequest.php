<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Concerns\ResolvesRouteDashboard;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * Renames a dashboard, makes it the default, or turns it global or back.
 * The client sends the `version` it loaded; a dashboard changed since
 * answers 409.
 */
final class UpdateDashboardRequest extends Request
{
    use ResolvesRouteDashboard;

    /**
     * Changing `is_global` either way needs the manage-global ability, even
     * on a dashboard the user owns. Sending the value it already has changes
     * nothing, so needs nothing more than `update`.
     */
    public function authorize(): bool
    {
        $dashboard = $this->dashboard();

        return $this->allows('update', $dashboard)
            && (! $this->changesGlobal($dashboard) || $this->allows('manageGlobal', DashboardModel::class));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return UpdateDashboardData::rules();
    }

    public function persist(): JsonResponse
    {
        $manager = app(DashboardManager::class);

        $dashboard = app(UpdateDashboardAction::class)->execute(
            $this->dashboard(),
            UpdateDashboardData::fromValidated($this->validated()),
            $manager->owner($this),
        );

        return $manager->resource($dashboard, $this)->response($this);
    }

    private function changesGlobal(DashboardModel $dashboard): bool
    {
        return $this->has('is_global') && $this->boolean('is_global') !== $dashboard->is_global;
    }
}
