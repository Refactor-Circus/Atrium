<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\CloneDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CloneDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Concerns\ResolvesRouteDashboard;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * Copies a dashboard the user can see into a new one of their own: 201 with
 * the copy. A dashboard they cannot see is not found (its binding).
 */
final class CloneDashboardRequest extends Request
{
    use ResolvesRouteDashboard;

    public function authorize(): bool
    {
        return $this->allows('clone', $this->dashboard());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return CloneDashboardData::rules();
    }

    public function persist(): JsonResponse
    {
        $manager = app(DashboardManager::class);

        $copy = app(CloneDashboardAction::class)->execute(
            $this->dashboard(),
            CloneDashboardData::fromValidated($this->validated()),
            $manager->owner($this),
        );

        return $manager->resource($copy, $this)->response($this)->setStatusCode(201);
    }
}
