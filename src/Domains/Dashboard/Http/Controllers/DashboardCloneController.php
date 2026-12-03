<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\CloneDashboardRequest;

final class DashboardCloneController
{
    /**
     * A copy is a new dashboard: it is stored, from the one it copies.
     */
    public function store(CloneDashboardRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
