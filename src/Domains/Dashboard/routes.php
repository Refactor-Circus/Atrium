<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardCloneController;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardController;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardLayoutController;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardShareController;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardWidgetController;

// Loaded inside Atrium's API group: `atrium.routes.prefix`, `atrium.routes.middleware`
// and the `atrium.` name prefix. Dashboards and placements are named by uuid (D-006).
Route::get('dashboard', [DashboardController::class, 'showDefault'])->name('dashboards.default');
Route::get('dashboards', [DashboardController::class, 'index'])->name('dashboards.index');
Route::post('dashboards', [DashboardController::class, 'store'])->name('dashboards.store');
Route::get('dashboards/{dashboard:uuid}', [DashboardController::class, 'show'])->name('dashboards.show');
Route::put('dashboards/{dashboard:uuid}', [DashboardController::class, 'update'])->name('dashboards.update');
Route::delete('dashboards/{dashboard:uuid}', [DashboardController::class, 'destroy'])->name('dashboards.destroy');
Route::put('dashboards/{dashboard:uuid}/layout', [DashboardLayoutController::class, 'update'])->name('dashboards.layout');
Route::get('dashboards/{dashboard:uuid}/widgets/{widget:uuid}', [DashboardWidgetController::class, 'show'])->name('dashboards.widgets.show')->scopeBindings();
Route::post('dashboards/{dashboard:uuid}/clone', [DashboardCloneController::class, 'store'])->name('dashboards.clone');

// A dashboard's shares, its owner's to manage. A share is named by its uuid,
// among the shares of the dashboard named (the requests look it up).
Route::get('dashboards/{dashboard:uuid}/shares', [DashboardShareController::class, 'index'])->name('dashboards.shares.index');
Route::post('dashboards/{dashboard:uuid}/shares', [DashboardShareController::class, 'store'])->name('dashboards.shares.store');
Route::patch('dashboards/{dashboard:uuid}/shares/{share:uuid}', [DashboardShareController::class, 'update'])->name('dashboards.shares.update')->scopeBindings();
Route::delete('dashboards/{dashboard:uuid}/shares/{share:uuid}', [DashboardShareController::class, 'destroy'])->name('dashboards.shares.destroy')->scopeBindings();
