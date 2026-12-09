<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use Workbench\App\Models\User;

beforeEach(function (): void {
    // With no `viewAtrium` gate defined, the route gate lets local through.
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
    $this->carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

function shareApiShare(DashboardModel $dashboard, User $with, SharePermission $permission = SharePermission::View, string $label = 'Bob'): DashboardShareModel
{
    return DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => $label,
    ]);
}

/**
 * @return array<string, mixed>
 */
function shareApiInput(User $with, array $overrides = []): array
{
    return [
        'audience_type' => 'user',
        'audience_id' => $with->getKey(),
        'permission' => 'view',
        'label' => 'Bob from sales',
        ...$overrides,
    ];
}

it('registers the share routes under the dashboard uuid', function (): void {
    $routes = [
        'atrium.dashboards.shares.index' => ['GET', 'dashboards/{dashboard}/shares'],
        'atrium.dashboards.shares.store' => ['POST', 'dashboards/{dashboard}/shares'],
        'atrium.dashboards.shares.update' => ['PATCH', 'dashboards/{dashboard}/shares/{share}'],
        'atrium.dashboards.shares.destroy' => ['DELETE', 'dashboards/{dashboard}/shares/{share}'],
    ];

    foreach ($routes as $name => [$method, $path]) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route->methods())->toContain($method)
            ->and($route->uri())->toEndWith($path)
            ->and($route->bindingFieldFor('dashboard'))->toBe('uuid');
    }

    expect(Route::getRoutes()->getByName('atrium.dashboards.shares.update')?->bindingFieldFor('share'))->toBe('uuid')
        ->and(Route::getRoutes()->getByName('atrium.dashboards.shares.destroy')?->bindingFieldFor('share'))->toBe('uuid');
});

it('lists a dashboard\'s shares for its owner', function (): void {
    $share = shareApiShare($this->dashboard, $this->bob, SharePermission::Edit, 'Bob (finance)');

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.shares.index', $this->dashboard))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'uuid' => $share->uuid,
            'audience_type' => 'user',
            'audience_id' => (string) $this->bob->getKey(),
            'label' => 'Bob (finance)',
            'permission' => 'edit',
        ]]]);
});

it('lists only the shares of the dashboard named', function (): void {
    $other = DashboardModel::query()->create(['name' => 'Other', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
    shareApiShare($other, $this->bob);

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.shares.index', $this->dashboard))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('refuses the share list to anyone but the owner', function (): void {
    shareApiShare($this->dashboard, $this->bob, SharePermission::Edit);

    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertForbidden();
    $this->actingAs($this->carl)->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertNotFound();
});

it('creates a share with 201 and upserts an existing pair with 200, with no duplicate row', function (): void {
    $created = $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), shareApiInput($this->bob))
        ->assertCreated()
        ->assertJsonPath('data.audience_type', 'user')
        ->assertJsonPath('data.audience_id', (string) $this->bob->getKey())
        ->assertJsonPath('data.label', 'Bob from sales')
        ->assertJsonPath('data.permission', 'view')
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.dashboard_id');

    $uuid = $created->json('data.uuid');

    expect(Str::isUuid($uuid))->toBeTrue();

    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), shareApiInput($this->bob, ['permission' => 'edit', 'label' => 'Robert']))
        ->assertOk()
        ->assertJsonPath('data.uuid', $uuid)
        ->assertJsonPath('data.permission', 'edit')
        ->assertJsonPath('data.label', 'Robert');

    expect(DashboardShareModel::query()->count())->toBe(1);
});

it('lets the shared user see the dashboard once it is shared', function (): void {
    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertNotFound();

    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), shareApiInput($this->bob))
        ->assertCreated();

    $this->actingAs($this->bob)
        ->getJson(route('atrium.dashboards.show', $this->dashboard))
        ->assertOk()
        ->assertJsonPath('data.permission', 'view');
});

it('answers a field-keyed 422 for bad share input', function (array $input, string $field): void {
    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field);

    expect(DashboardShareModel::query()->count())->toBe(0);
})->with([
    // Bound closures: they run after beforeEach, with the test as $this.
    'an unknown alias' => [fn (): array => shareApiInput($this->bob, ['audience_type' => 'planet']), 'audience_type'],
    'an audience id with no audience' => [fn (): array => shareApiInput($this->bob, ['audience_id' => 99999]), 'audience_id'],
    'sharing with yourself' => [fn (): array => shareApiInput($this->ann), 'audience_id'],
    'an invalid permission' => [fn (): array => shareApiInput($this->bob, ['permission' => 'owner']), 'permission'],
    'a missing label' => [fn (): array => array_diff_key(shareApiInput($this->bob), ['label' => true]), 'label'],
    'a non-string label' => [fn (): array => shareApiInput($this->bob, ['label' => 12]), 'label'],
]);

it('answers a 422 keyed dashboard for sharing a global dashboard', function (): void {
    Gate::define('manageAtriumGlobalDashboards', fn (User $user): bool => $user->is($this->ann));
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);

    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.shares.store', $global), shareApiInput($this->bob))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('dashboard');

    expect(DashboardShareModel::query()->count())->toBe(0);
});

it('refuses sharing to an editor, a viewer and a stranger', function (): void {
    shareApiShare($this->dashboard, $this->bob, SharePermission::Edit);

    $this->actingAs($this->bob)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), shareApiInput($this->carl))
        ->assertForbidden();

    $this->actingAs($this->carl)
        ->postJson(route('atrium.dashboards.shares.store', $this->dashboard), shareApiInput($this->carl))
        ->assertNotFound();

    expect(DashboardShareModel::query()->count())->toBe(1);
});

it('updates one share by uuid: its permission and its label', function (): void {
    $share = shareApiShare($this->dashboard, $this->bob, SharePermission::View, 'Bob');

    $this->actingAs($this->ann)
        ->patchJson(route('atrium.dashboards.shares.update', [$this->dashboard, $share]), ['permission' => 'edit', 'label' => 'Robert'])
        ->assertOk()
        ->assertJsonPath('data.uuid', $share->uuid)
        ->assertJsonPath('data.permission', 'edit')
        ->assertJsonPath('data.label', 'Robert');

    $stored = $share->fresh();

    expect($stored?->permission)->toBe(SharePermission::Edit)
        ->and($stored?->label)->toBe('Robert');
});

it('answers a field-keyed 422 for a bad share update', function (array $input, string $field): void {
    $share = shareApiShare($this->dashboard, $this->bob);

    $this->actingAs($this->ann)
        ->patchJson(route('atrium.dashboards.shares.update', [$this->dashboard, $share]), $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor($field);
})->with([
    'a non-string label' => [['label' => 12], 'label'],
    'an empty label' => [['label' => ''], 'label'],
    'an invalid permission' => [['permission' => 'owner'], 'permission'],
]);

it('refuses a share update to anyone but the owner', function (): void {
    $share = shareApiShare($this->dashboard, $this->bob, SharePermission::Edit);

    $this->actingAs($this->bob)
        ->patchJson(route('atrium.dashboards.shares.update', [$this->dashboard, $share]), ['permission' => 'view'])
        ->assertForbidden();

    expect($share->fresh()?->permission)->toBe(SharePermission::Edit);
});

it('does not find a share through another dashboard, or one that does not exist', function (): void {
    $other = DashboardModel::query()->create(['name' => 'Other', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
    $share = shareApiShare($other, $this->bob);

    $this->actingAs($this->ann)
        ->patchJson(route('atrium.dashboards.shares.update', [$this->dashboard, $share]), ['label' => 'X'])
        ->assertNotFound();

    $this->actingAs($this->ann)
        ->deleteJson(route('atrium.dashboards.shares.destroy', [$this->dashboard, $share]))
        ->assertNotFound();

    $this->actingAs($this->ann)
        ->deleteJson(route('atrium.dashboards.shares.destroy', [$this->dashboard, (string) Str::uuid()]))
        ->assertNotFound();

    $this->actingAs($this->ann)
        ->deleteJson(route('atrium.dashboards.shares.destroy', [$this->dashboard, 'not-a-uuid']))
        ->assertNotFound();

    expect($share->fresh()?->label)->toBe('Bob');
});

it('removes a share by uuid with 204', function (): void {
    $share = shareApiShare($this->dashboard, $this->bob);

    $this->actingAs($this->ann)
        ->deleteJson(route('atrium.dashboards.shares.destroy', [$this->dashboard, $share]))
        ->assertNoContent();

    expect(DashboardShareModel::query()->count())->toBe(0);

    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertNotFound();
});

it('refuses removing a share to anyone but the owner', function (): void {
    $share = shareApiShare($this->dashboard, $this->bob, SharePermission::Edit);

    $this->actingAs($this->bob)
        ->deleteJson(route('atrium.dashboards.shares.destroy', [$this->dashboard, $share]))
        ->assertForbidden();

    expect(DashboardShareModel::query()->count())->toBe(1);
});

it('asks a guest to sign in', function (): void {
    $this->getJson(route('atrium.dashboards.shares.index', $this->dashboard))->assertUnauthorized();
});
