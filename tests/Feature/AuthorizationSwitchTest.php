<?php

declare(strict_types=1);

use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsUpdateTool;
use RefactorCircus\Atrium\Support\Authorization\Authorization;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * `atrium.authorization.enabled` (D-020): on by default, Atrium checks the
 * `atrium.view` ability and the manage-global ability; off, every signed-in
 * user passes both, while the route guard still authenticates and dashboard
 * ownership and shares still decide personal dashboards.
 */

beforeEach(function (): void {
    // Outside local, with no gate defined and no role store, nothing grants
    // Atrium's abilities.
    $this->withEnvironment('production');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

it('is on by default and checks the abilities', function (): void {
    expect(config('atrium.authorization.enabled'))->toBeTrue()
        ->and(Authorization::enabled())->toBeTrue();

    $this->actingAs($this->ann)->getJson(route('atrium.shell'))->assertForbidden();

    expect($this->ann->can('manageGlobal', DashboardModel::class))->toBeFalse();
});

it('lets every signed-in user past the abilities while off', function (): void {
    config()->set('atrium.authorization.enabled', false);

    expect(Authorization::enabled())->toBeFalse();

    $this->actingAs($this->bob)->getJson(route('atrium.shell'))->assertOk();
    $this->actingAs($this->bob)->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])->assertCreated();

    expect($this->bob->can('manageGlobal', DashboardModel::class))->toBeTrue()
        ->and(DashboardModel::query()->where('is_global', true)->count())->toBe(1);
});

it('still reads a plain bool from a config published before 2.1', function (): void {
    config()->set('atrium.authorization', false);

    expect(Authorization::enabled())->toBeFalse();

    $this->actingAs($this->bob)->getJson(route('atrium.shell'))->assertOk();
});

it('keeps authenticating guests while off', function (): void {
    config()->set('atrium.authorization.enabled', false);

    $this->getJson(route('atrium.shell'))->assertUnauthorized();
});

it('keeps dashboard ownership and shares while off', function (): void {
    config()->set('atrium.authorization.enabled', false);

    // Another user's personal dashboard stays out of sight.
    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertNotFound();

    DashboardShareModel::query()->create([
        'dashboard_id' => $this->dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $this->bob->getKey(),
        'permission' => SharePermission::View,
        'label' => 'Bob',
    ]);

    // A view share still only lets them look.
    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))
        ->assertOk()
        ->assertJsonPath('meta.abilities.update', false)
        ->assertJsonPath('meta.abilities.delete', false);
    $this->actingAs($this->bob)->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Mine', 'version' => 1])->assertForbidden();
    $this->actingAs($this->bob)->deleteJson(route('atrium.dashboards.destroy', $this->dashboard))->assertForbidden();

    McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => 'Mine', 'version' => 1], 'forbidden');

    expect($this->dashboard->fresh()?->name)->toBe('Ops');
});

it('lets the MCP tools manage global dashboards while off, as the routes do', function (): void {
    config()->set('atrium.authorization.enabled', false);

    $this->actingAs($this->bob);

    McpCall::ok(DashboardsStoreTool::class, ['name' => 'Everyone', 'is_global' => true]);

    expect(DashboardModel::query()->where('is_global', true)->count())->toBe(1);
});

it('refuses the MCP tools global dashboards while on', function (): void {
    $this->actingAs($this->bob);

    McpCall::fails(DashboardsStoreTool::class, ['name' => 'Everyone', 'is_global' => true], 'forbidden');
});
