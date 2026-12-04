<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesUpdateTool;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The share tools (AC 11, 19): a dashboard's shares, its owner's to list,
 * add, change and remove, through the same actions, Data rules and policy
 * as the share routes.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
    $this->carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

function shareToolsShare(DashboardModel $dashboard, User $with, SharePermission $permission = SharePermission::View): DashboardShareModel
{
    return DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => $with->name,
    ]);
}

it('lists the shares as the route does', function (): void {
    shareToolsShare($this->dashboard, $this->bob, SharePermission::Edit);
    shareToolsShare($this->dashboard, $this->carl);

    $http = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertOk()->json();

    expect(McpCall::ok(DashboardsSharesIndexTool::class, ['dashboard' => $this->dashboard->uuid]))->toBe($http)
        ->and($http['data'])->toHaveCount(2);
});

it('sends an empty list for a dashboard with no shares', function (): void {
    $this->actingAs($this->ann);

    expect(McpCall::ok(DashboardsSharesIndexTool::class, ['dashboard' => $this->dashboard->uuid]))->toBe(['data' => []]);
});

it('shares, then upserts the same audience with no second row', function (): void {
    $this->actingAs($this->ann);

    $input = ['dashboard' => $this->dashboard->uuid, 'audience_type' => 'user', 'audience_id' => (string) $this->bob->getKey(), 'permission' => 'view', 'label' => 'Bob'];

    $created = McpCall::ok(DashboardsSharesStoreTool::class, $input);
    $upserted = McpCall::ok(DashboardsSharesStoreTool::class, [...$input, 'permission' => 'edit', 'label' => 'Bob (sales)']);

    $share = DashboardShareModel::query()->sole();

    expect($created['data'])->toBe([
        'uuid' => $share->uuid,
        'audience_type' => 'user',
        'audience_id' => (string) $this->bob->getKey(),
        'label' => 'Bob',
        'permission' => 'view',
    ])
        ->and($upserted['data']['uuid'])->toBe($share->uuid)
        ->and($upserted['data']['permission'])->toBe('edit')
        ->and($upserted['data']['label'])->toBe('Bob (sales)');
});

it('changes one share by uuid, as the update route does', function (): void {
    $share = shareToolsShare($this->dashboard, $this->bob);

    $this->actingAs($this->ann);

    $updated = McpCall::ok(DashboardsSharesUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid, 'label' => 'Robert']);

    expect($updated['data']['label'])->toBe('Robert')
        ->and($updated['data']['permission'])->toBe('view')
        ->and($updated)->toBe(['data' => $this->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->json('data.0')]);
});

it('removes one share by uuid', function (): void {
    $share = shareToolsShare($this->dashboard, $this->bob);

    $this->actingAs($this->ann);

    $result = McpCall::tool(DashboardsSharesDestroyTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid]);

    expect($result['isError'])->toBeFalse()
        ->and(DashboardShareModel::query()->exists())->toBeFalse();
});

it('answers forbidden to anyone but the owner, as the routes answer 403', function (): void {
    $share = shareToolsShare($this->dashboard, $this->bob, SharePermission::Edit);

    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertForbidden();

    McpCall::fails(DashboardsSharesIndexTool::class, ['dashboard' => $this->dashboard->uuid], 'forbidden');
    McpCall::fails(DashboardsSharesStoreTool::class, ['dashboard' => $this->dashboard->uuid, 'audience_type' => 'user', 'audience_id' => (string) $this->carl->getKey(), 'permission' => 'view', 'label' => 'Carl'], 'forbidden');
    McpCall::fails(DashboardsSharesUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid, 'permission' => 'view'], 'forbidden');
    McpCall::fails(DashboardsSharesDestroyTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid], 'forbidden');

    expect($share->fresh()?->permission)->toBe(SharePermission::Edit);
});

it('answers not_found for a dashboard the user cannot see, and for a share of another dashboard', function (): void {
    $other = DashboardModel::query()->create(['name' => 'Other', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
    $share = shareToolsShare($other, $this->bob);

    $this->actingAs($this->carl)->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertNotFound();
    McpCall::fails(DashboardsSharesIndexTool::class, ['dashboard' => $this->dashboard->uuid], 'not_found');

    $this->actingAs($this->ann)
        ->patchJson(route('atrium.dashboards.shares.update', [$this->dashboard, $share->uuid]), ['label' => 'Nope'])
        ->assertNotFound();

    McpCall::fails(DashboardsSharesUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid, 'label' => 'Nope'], 'not_found');
    McpCall::fails(DashboardsSharesDestroyTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => (string) Str::uuid()], 'not_found');
});

it('answers validation keyed by field, as the store route answers 422', function (array $input, string $field): void {
    $base = ['audience_type' => 'user', 'audience_id' => (string) $this->bob->getKey(), 'permission' => 'view', 'label' => 'Bob'];

    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), [...$base, ...$input])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    McpCall::fails(DashboardsSharesStoreTool::class, ['dashboard' => $this->dashboard->uuid, ...$base, ...$input], 'validation', [$field]);
})->with([
    'an unknown alias' => [['audience_type' => 'planet'], 'audience_type'],
    'no such audience' => [['audience_id' => '999999'], 'audience_id'],
    'a bad permission' => [['permission' => 'own'], 'permission'],
    'no label' => [['label' => null], 'label'],
]);

it('answers validation keyed by audience_id for sharing with oneself', function (): void {
    $this->actingAs($this->ann);

    McpCall::fails(DashboardsSharesStoreTool::class, ['dashboard' => $this->dashboard->uuid, 'audience_type' => 'user', 'audience_id' => (string) $this->ann->getKey(), 'permission' => 'view', 'label' => 'Me'], 'validation', ['audience_id']);
});

it('answers validation keyed by label for an empty label on update', function (): void {
    $share = shareToolsShare($this->dashboard, $this->bob);

    $this->actingAs($this->ann);

    McpCall::fails(DashboardsSharesUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'share' => $share->uuid, 'label' => ''], 'validation', ['label']);
});
