<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\CreateDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CreateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareDeletedEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => bcrypt('x')]);
    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
});

/**
 * Grant the manage-global ability to the admin alone.
 */
function globalGrantAdmin(): void
{
    Gate::define('manageAtriumGlobalDashboards', fn (User $user): bool => $user->email === 'admin@example.com');
}

function globalDashboard(string $name = 'Company'): DashboardModel
{
    return DashboardModel::query()->create(['name' => $name, 'is_global' => true]);
}

function globalOwned(User $owner, array $attributes = []): DashboardModel
{
    return DashboardModel::query()->create(['name' => 'Mine', 'owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey(), ...$attributes]);
}

it('denies managing global dashboards while the ability is undefined', function (): void {
    $global = globalDashboard();

    expect(config('atrium.abilities.manage_global_dashboards'))->toBe('atrium.dashboards.manage-global')
        ->and($this->admin->can('manageGlobal', DashboardModel::class))->toBeFalse()
        ->and($this->admin->can('view', $global))->toBeTrue()
        ->and($this->admin->can('update', $global))->toBeFalse()
        ->and($this->admin->can('delete', $global))->toBeFalse()
        ->and($this->admin->can('share', $global))->toBeFalse();

    $this->actingAs($this->admin)->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])->assertForbidden();
    $this->actingAs($this->admin)->putJson(route('atrium.dashboards.update', $global), ['name' => 'X', 'version' => 1])->assertForbidden();
    $this->actingAs($this->admin)->putJson(route('atrium.dashboards.layout', $global), ['version' => 1, 'widgets' => []])->assertForbidden();
    $this->actingAs($this->admin)->deleteJson(route('atrium.dashboards.destroy', $global))->assertForbidden();

    expect(DashboardModel::query()->count())->toBe(1);
});

it('reads the ability name from the config', function (): void {
    config()->set('atrium.abilities.manage_global_dashboards', 'curateDashboards');
    Gate::define('curateDashboards', fn (User $user): bool => true);

    expect($this->ann->can('manageGlobal', DashboardModel::class))->toBeTrue()
        ->and($this->ann->can('update', globalDashboard()))->toBeTrue();
});

it('lets a user with the ability create, update, lay out and delete a global dashboard', function (): void {
    globalGrantAdmin();

    $this->actingAs($this->admin)
        ->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])
        ->assertCreated()
        ->assertJsonPath('data.is_global', true)
        ->assertJsonPath('data.owned', false)
        ->assertJsonPath('data.permission', 'edit');

    $global = DashboardModel::query()->sole();

    expect($global->is_global)->toBeTrue()
        ->and($global->owner_type)->toBeNull()
        ->and($global->owner_id)->toBeNull();

    $this->actingAs($this->admin)->putJson(route('atrium.dashboards.update', $global), ['name' => 'All hands', 'version' => 1])->assertOk();
    $this->actingAs($this->admin)->putJson(route('atrium.dashboards.layout', $global), ['version' => 2, 'widgets' => []])->assertOk();
    $this->actingAs($this->admin)->deleteJson(route('atrium.dashboards.destroy', $global))->assertNoContent();

    expect(DashboardModel::query()->count())->toBe(0);
});

it('sends owned false and permission edit or view on a global dashboard', function (): void {
    globalGrantAdmin();
    $global = globalDashboard();

    $this->actingAs($this->admin)
        ->getJson(route('atrium.dashboards.show', $global))
        ->assertOk()
        ->assertJsonPath('data.is_global', true)
        ->assertJsonPath('data.owned', false)
        ->assertJsonPath('data.permission', 'edit')
        ->assertJsonPath('meta.abilities', ['update' => true, 'delete' => true, 'share' => true, 'clone' => true]);

    // A non-owner without the ability sees view.
    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $global))
        ->assertOk()
        ->assertJsonPath('data.owned', false)
        ->assertJsonPath('data.permission', 'view')
        ->assertJsonPath('meta.abilities', ['update' => false, 'delete' => false, 'share' => false, 'clone' => true]);
});

it('makes a dashboard global in one go: no owner, no shares, no default', function (): void {
    globalGrantAdmin();

    $dashboard = globalOwned($this->admin, ['is_default' => true]);

    foreach ([$this->ann, User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')])] as $user) {
        DashboardShareModel::query()->create([
            'dashboard_id' => $dashboard->id,
            'audience_type' => 'user',
            'audience_id' => (string) $user->getKey(),
            'permission' => SharePermission::View,
            'label' => $user->name,
        ]);
    }

    Event::fake([DashboardShareDeletedEvent::class]);

    $this->actingAs($this->admin)
        ->putJson(route('atrium.dashboards.update', $dashboard), ['is_global' => true, 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_global', true)
        ->assertJsonPath('data.is_default', false)
        ->assertJsonPath('data.owned', false);

    $fresh = $dashboard->fresh();

    expect($fresh?->is_global)->toBeTrue()
        ->and($fresh?->owner_id)->toBeNull()
        ->and($fresh?->owner_type)->toBeNull()
        ->and($fresh?->is_default)->toBeFalse()
        ->and(DashboardShareModel::query()->count())->toBe(0);

    Event::assertDispatchedTimes(DashboardShareDeletedEvent::class, 2);
});

it('makes a global dashboard personal again, owned by the actor', function (): void {
    globalGrantAdmin();
    $global = globalDashboard();

    $this->actingAs($this->admin)
        ->putJson(route('atrium.dashboards.update', $global), ['is_global' => false, 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_global', false)
        ->assertJsonPath('data.owned', true)
        ->assertJsonPath('data.permission', 'owner');

    expect($global->fresh()?->isOwnedBy($this->admin))->toBeTrue()
        ->and($global->fresh()?->is_global)->toBeFalse();
});

it('needs the ability to change is_global either way, even on a dashboard the actor owns', function (): void {
    $mine = globalOwned($this->ann);

    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.update', $mine), ['is_global' => true, 'version' => 1])
        ->assertForbidden();

    // Sending the value it already has changes nothing, so needs nothing.
    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.update', $mine), ['is_global' => false, 'name' => 'Renamed', 'version' => 1])
        ->assertOk();

    $global = globalDashboard();

    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.update', $global), ['is_global' => false, 'version' => 1])
        ->assertForbidden();

    expect($mine->fresh()?->is_global)->toBeFalse()
        ->and($global->fresh()?->is_global)->toBeTrue();
});

it('refuses is_default on a global dashboard', function (): void {
    globalGrantAdmin();
    $global = globalDashboard();

    $this->actingAs($this->admin)
        ->putJson(route('atrium.dashboards.update', $global), ['is_default' => true, 'version' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('is_default');

    expect($global->fresh()?->is_default)->toBeFalse()
        ->and($global->fresh()?->version)->toBe(1);
});

it('rejects an is_global that is not a boolean', function (): void {
    $this->actingAs($this->ann)
        ->postJson(route('atrium.dashboards.store'), ['name' => 'Ops', 'is_global' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('is_global');
});

it('creates and toggles global dashboards through the actions', function (): void {
    $global = app(CreateDashboardAction::class)->execute(new CreateDashboardData('Company', isGlobal: true), $this->admin);

    expect($global->is_global)->toBeTrue()
        ->and($global->owner_id)->toBeNull();

    $personal = app(UpdateDashboardAction::class)->execute($global, new UpdateDashboardData(isGlobal: false), $this->ann);

    expect($personal->is_global)->toBeFalse()
        ->and($personal->isOwnedBy($this->ann))->toBeTrue();
});

it('refuses to make a dashboard personal without an actor to own it', function (): void {
    $global = globalDashboard();

    expect(fn () => app(UpdateDashboardAction::class)->execute($global, new UpdateDashboardData(isGlobal: false)))
        ->toThrow(ValidationException::class);

    expect($global->fresh()?->is_global)->toBeTrue();
});
