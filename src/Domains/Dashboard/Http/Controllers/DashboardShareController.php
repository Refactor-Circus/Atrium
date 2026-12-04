<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\DeleteDashboardShareRequest;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\IndexDashboardShareRequest;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\StoreDashboardShareRequest;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\UpdateDashboardShareRequest;

final class DashboardShareController
{
    public function index(IndexDashboardShareRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StoreDashboardShareRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function update(UpdateDashboardShareRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function destroy(DeleteDashboardShareRequest $request): Response
    {
        return $request->persist();
    }
}
