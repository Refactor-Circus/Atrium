<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    app(WidgetRegistry::class)
        ->add(WidgetDefinition::make('app.orders')->label('Orders')->resolve(fn (): array => ['count' => 3]))
        // Only Ann may use it: it decides on the request's user.
        ->add(WidgetDefinition::make('app.ann-only')
            ->authorize(fn (Request $request): bool => $request->user()?->email === 'ann@example.com')
            ->resolve(fn (): array => ['secret' => true]))
        ->add(WidgetDefinition::make('app.ann-only-lazy')
            ->lazy()
            ->authorize(fn (Request $request): bool => $request->user()?->email === 'ann@example.com')
            ->resolve(fn (): array => ['secret' => true]));

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
    $this->carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ann\'s board',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

function visibilityShare(DashboardModel $dashboard, User $with, SharePermission $permission): DashboardShareModel
{
    return DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => $with->name,
    ]);
}

it('lets a user view what they own, what is global and what is shared with them, and nothing else', function (): void {
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);
    $shared = DashboardModel::query()->create(['name' => 'Bob\'s shared', 'owner_type' => $this->bob->getMorphClass(), 'owner_id' => $this->bob->getKey()]);
    $private = DashboardModel::query()->create(['name' => 'Bob\'s private', 'owner_type' => $this->bob->getMorphClass(), 'owner_id' => $this->bob->getKey()]);

    visibilityShare($shared, $this->ann, SharePermission::View);

    expect(DashboardModel::query()->visibleTo($this->ann)->orderBy('id')->pluck('name')->all())
        ->toBe(['Ann\'s board', 'Company', 'Bob\'s shared'])
        ->and($this->ann->can('view', $this->dashboard))->toBeTrue()
        ->and($this->ann->can('view', $global))->toBeTrue()
        ->and($this->ann->can('view', $shared))->toBeTrue()
        ->and($this->ann->can('view', $private))->toBeFalse();
});

it('lets a view share read but not change, and an edit share update and lay out but not delete or share', function (): void {
    visibilityShare($this->dashboard, $this->bob, SharePermission::View);
    visibilityShare($this->dashboard, $this->carl, SharePermission::Edit);

    expect($this->bob->can('view', $this->dashboard))->toBeTrue()
        ->and($this->bob->can('update', $this->dashboard))->toBeFalse()
        ->and($this->carl->can('update', $this->dashboard))->toBeTrue()
        ->and($this->carl->can('delete', $this->dashboard))->toBeFalse()
        ->and($this->carl->can('share', $this->dashboard))->toBeFalse()
        ->and($this->ann->can('share', $this->dashboard))->toBeTrue()
        ->and($this->ann->can('delete', $this->dashboard))->toBeTrue();

    $this->actingAs($this->bob)
        ->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Bob\'s now', 'version' => 1])
        ->assertForbidden();

    $this->actingAs($this->bob)
        ->putJson(route('atrium.dashboards.layout', $this->dashboard), ['version' => 1, 'widgets' => []])
        ->assertForbidden();

    $this->actingAs($this->carl)
        ->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Renamed by Carl', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed by Carl')
        ->assertJsonPath('data.owned', false)
        ->assertJsonPath('data.permission', 'edit')
        ->assertJsonPath('meta.abilities', ['update' => true, 'delete' => false, 'share' => false, 'clone' => true]);

    $this->actingAs($this->carl)
        ->putJson(route('atrium.dashboards.layout', $this->dashboard), [
            'version' => 2,
            'widgets' => [['widget_key' => 'app.orders', 'settings' => ['range' => 'week']]],
        ])
        ->assertOk()
        ->assertJsonPath('data.widgets.0.settings', ['range' => 'week']);

    $this->actingAs($this->carl)
        ->deleteJson(route('atrium.dashboards.destroy', $this->dashboard))
        ->assertForbidden();

    expect($this->dashboard->fresh()?->isOwnedBy($this->ann))->toBeTrue();
});

it('refuses an edit share changing the owner\'s default flag, keyed is_default', function (): void {
    visibilityShare($this->dashboard, $this->carl, SharePermission::Edit);

    $this->actingAs($this->carl)
        ->putJson(route('atrium.dashboards.update', $this->dashboard), ['is_default' => true, 'version' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_default']);

    // Sending the flag it already has changes nothing, so is no refusal.
    $this->actingAs($this->carl)
        ->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Carl\'s rename', 'is_default' => false, 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.is_default', false);

    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.update', $this->dashboard), ['is_default' => true, 'version' => 2])
        ->assertOk()
        ->assertJsonPath('data.is_default', true);

    expect($this->dashboard->fresh()?->is_default)->toBeTrue();
});

it('lets the strongest of a user\'s shares win', function (): void {
    visibilityShare($this->dashboard, $this->bob, SharePermission::View);

    expect($this->bob->can('update', $this->dashboard))->toBeFalse();

    // A second audience of Bob's gives edit: through a team, say.
    DashboardShareModel::query()->create([
        'dashboard_id' => $this->dashboard->id,
        'audience_type' => 'crew',
        'audience_id' => '9',
        'permission' => SharePermission::Edit,
        'label' => 'Crew',
    ]);

    app()->instance(
        ResolvesAudiences::class,
        new class implements ResolvesAudiences
        {
            public function audiences(Model $user): array
            {
                return ['user' => [$user->getKey()], 'crew' => [9]];
            }
        },
    );
    app()->forgetScopedInstances();

    expect($this->bob->can('update', $this->dashboard))->toBeTrue()
        ->and($this->carl->can('view', $this->dashboard))->toBeTrue();
});

it('answers 404 for a dashboard the user cannot view, on every dashboard route', function (): void {
    $placement = $this->dashboard->widgets()->create(['widget_key' => 'app.orders']);

    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertNotFound();
    $this->actingAs($this->bob)->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'X', 'version' => 1])->assertNotFound();
    $this->actingAs($this->bob)->putJson(route('atrium.dashboards.layout', $this->dashboard), ['version' => 1, 'widgets' => []])->assertNotFound();
    $this->actingAs($this->bob)->deleteJson(route('atrium.dashboards.destroy', $this->dashboard))->assertNotFound();
    $this->actingAs($this->bob)->getJson(route('atrium.dashboards.widgets.show', [$this->dashboard, $placement]))->assertNotFound();

    expect($this->dashboard->fresh())->not->toBeNull();
});

it('resolves widgets as the viewer, not the owner, on a shared dashboard', function (): void {
    $orders = $this->dashboard->widgets()->create(['widget_key' => 'app.orders', 'sort' => 0]);
    $private = $this->dashboard->widgets()->create(['widget_key' => 'app.ann-only', 'sort' => 1]);
    $lazy = $this->dashboard->widgets()->create(['widget_key' => 'app.ann-only-lazy', 'sort' => 2]);

    visibilityShare($this->dashboard, $this->bob, SharePermission::View);

    // The owner gets the data.
    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $this->dashboard))
        ->assertOk()
        ->assertJsonPath('data.widgets.1.uuid', $private->uuid)
        ->assertJsonPath('data.widgets.1.data', ['secret' => true]);

    // The viewer may not use the widget: its placement is denied, the rest load.
    $this->actingAs($this->bob)
        ->getJson(route('atrium.dashboards.show', $this->dashboard))
        ->assertOk()
        ->assertJsonPath('data.widgets.0.uuid', $orders->uuid)
        ->assertJsonPath('data.widgets.0.data', ['count' => 3])
        ->assertJsonPath('data.widgets.1.uuid', $private->uuid)
        ->assertJsonPath('data.widgets.1.data', null);

    $this->actingAs($this->bob)
        ->getJson(route('atrium.dashboards.widgets.show', [$this->dashboard, $lazy]))
        ->assertNotFound();

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.widgets.show', [$this->dashboard, $lazy]))
        ->assertOk()
        ->assertJsonPath('data.data', ['secret' => true]);

    expect(DashboardWidgetModel::query()->count())->toBe(3);
});
