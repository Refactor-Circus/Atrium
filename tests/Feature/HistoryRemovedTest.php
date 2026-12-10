<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Domains\Plugins\Support\Plugin;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/*
 * The history screen, its audit components and the History nav item moved
 * to refactor-circus/keen (D-009, D-014, D-016). Atrium keeps no trace of them.
 * Keen serves Atrium's history as JSON (`atrium.history.index`), never a page.
 */

it('no longer serves a package history page', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    // A registered package: Atrium's page once opened its history.
    app(PackageRegistry::class)->register(Package::make('billing', 'Billing')->label('Billing'));

    // The path is the front end's now: Atrium's page, which renders no
    // history; no route of Atrium's serves one.
    expect(Route::getRoutes()->match(Request::create('/atrium/history/billing'))->getName())->toBe('atrium.app');

    expect(Route::has('atrium.history.show'))->toBeFalse();
});

it('ships neither the history controller nor the audit components', function (): void {
    $root = dirname(__DIR__, 2);

    expect(class_exists('RefactorCircus\\Atrium\\Domains\\History\\Http\\Controllers\\HistoryController'))->toBeFalse()
        ->and(class_exists('RefactorCircus\\Atrium\\Domains\\History\\HistoryServiceProvider'))->toBeFalse()
        ->and(is_dir($root.'/src/Domains/History'))->toBeFalse()
        ->and(file_exists($root.'/resources/views/history/show.blade.php'))->toBeFalse()
        ->and(file_exists($root.'/resources/views/components/audit-trail.blade.php'))->toBeFalse()
        ->and(is_dir($root.'/resources/views/components/audit'))->toBeFalse();
});

it('gives plugins no history nav item', function (): void {
    expect(method_exists(Plugin::class, 'historyNavItem'))->toBeFalse();
});
