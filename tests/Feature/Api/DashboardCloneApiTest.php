<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CloneDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use Workbench\App\Models\User;

beforeEach(function (): void {
    // With no `viewAtrium` gate defined, the route gate lets local through.
    $this->withEnvironment('local');

    app(WidgetRegistry::class)->add(WidgetDefinition::make('app.orders')->label('Orders')->resolve(fn (array $settings): array => ['settings' => $settings]));

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
        'is_default' => true,
    ]);

    $this->dashboard->widgets()->create([
        'widget_key' => 'app.orders',
        'grid_row' => 1, 'grid_column' => 1, 'grid_width' => 6, 'grid_height' => 3,
        'settings' => ['limit' => 5],
        'sort' => 0,
    ]);
});

function cloneApiShare(DashboardModel $dashboard, User $with, SharePermission $permission = SharePermission::View): void
{
    DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => $with->name,
    ]);
}

it('registers the clone route as a POST under the dashboard uuid', function (): void {
    $route = Route::getRoutes()->getByName('atrium.dashboards.clone');

    expect($route)->not->toBeNull()
        ->and($route->methods())->toBe(['POST'])
        ->and($route->uri())->toEndWith('dashboards/{dashboard}/clone')
        ->and($route->bindingFieldFor('dashboard'))->toBe('uuid');
});

it('clones a dashboard with 201 and the new dashboard resource', function (): void {
    $response = $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.clone', $this->dashboard))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Ops (copy)')
        ->assertJsonPath('data.is_default', false)
        ->assertJsonPath('data.is_global', false)
        ->assertJsonPath('data.owned', true)
        ->assertJsonPath('data.permission', 'owner')
        ->assertJsonPath('data.version', 1)
        ->assertJsonCount(1, 'data.widgets')
        ->assertJsonPath('data.widgets.0.key', 'app.orders')
        ->assertJsonPath('data.widgets.0.settings', ['limit' => 5])
        ->assertJsonPath('meta.abilities', ['update' => true, 'delete' => true, 'share' => true, 'clone' => true]);

    $uuid = $response->json('data.uuid');

    expect(Str::isUuid($uuid))->toBeTrue()
        ->and($uuid)->not->toBe($this->dashboard->uuid)
        ->and($response->json('data.widgets.0.uuid'))->not->toBe($this->dashboard->widgets()->sole()->uuid)
        ->and(DashboardModel::query()->count())->toBe(2);

    $this->actingAs($this->ann)->getJson(route('atrium.dashboards.show', $uuid))->assertOk();
});

it('names the copy as asked', function (): void {
    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.clone', $this->dashboard), ['name' => 'Ops for me'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Ops for me');
});

it('answers a field-keyed 422 for a bad name', function (mixed $name): void {
    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.clone', $this->dashboard), ['name' => $name])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('name');

    expect(DashboardModel::query()->count())->toBe(1);
})->with([
    'too long' => [str_repeat('a', CloneDashboardData::NAME_MAX_LENGTH + 1)],
    'not a string' => [['Ops']],
]);

it('lets a user clone a dashboard shared with them, into one of their own without its shares', function (): void {
    cloneApiShare($this->dashboard, $this->bob);

    $uuid = $this->actingAs($this->bob)
        ->postJson(route('atrium.dashboards.clone', $this->dashboard))
        ->assertCreated()
        ->assertJsonPath('data.owned', true)
        ->assertJsonPath('data.permission', 'owner')
        ->json('data.uuid');

    $copy = DashboardModel::query()->where('uuid', $uuid)->sole();

    expect($copy->isOwnedBy($this->bob))->toBeTrue()
        ->and($copy->shares()->count())->toBe(0);
});

it('clones a global dashboard into an owned, non-global copy', function (): void {
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);

    $this->actingAs($this->bob)
        ->postJson(route('atrium.dashboards.clone', $global))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Company (copy)')
        ->assertJsonPath('data.is_global', false)
        ->assertJsonPath('data.is_default', false)
        ->assertJsonPath('data.owned', true);
});

it('does not find a dashboard the user cannot see', function (): void {
    $this->actingAs($this->bob)
        ->postJson(route('atrium.dashboards.clone', $this->dashboard))
        ->assertNotFound();

    $this->actingAs($this->bob)
        ->postJson(route('atrium.dashboards.clone', (string) Str::uuid()))
        ->assertNotFound();

    expect(DashboardModel::query()->count())->toBe(1);
});

it('asks a guest to sign in', function (): void {
    $this->postJson(route('atrium.dashboards.clone', $this->dashboard))->assertUnauthorized();
});
