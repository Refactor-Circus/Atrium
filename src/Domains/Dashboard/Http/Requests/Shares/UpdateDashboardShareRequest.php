<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardShareAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardShareData;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\Concerns\ResolvesRouteShare;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * Changes one share, named by its uuid: its permission, its label, or both.
 */
final class UpdateDashboardShareRequest extends Request
{
    use ResolvesRouteShare;

    public function authorize(): bool
    {
        return $this->allows('update', $this->share());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return UpdateDashboardShareData::rules();
    }

    public function persist(): JsonResponse
    {
        $share = app(UpdateDashboardShareAction::class)->execute(
            $this->share(),
            UpdateDashboardShareData::fromValidated($this->validated()),
        );

        return DashboardShareResource::make($share)->response($this);
    }
}
