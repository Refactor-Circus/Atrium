<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsCloneTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDefaultTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsLayoutTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsUpdateTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsWidgetsShowTool;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The Dashboard domain's tools (AC 11): each answers with the payload its
 * route sends, through the same actions, Data rules and policy, and refuses
 * what the route refuses with `forbidden`, `not_found`, `validation` (keyed
 * by field) or `conflict`.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    app(WidgetRegistry::class)
        ->add(WidgetDefinition::make('app.orders')->label('Orders')->resolve(fn (array $settings): array => ['count' => 3]))
        ->add(WidgetDefinition::make('app.feed')->label('Feed')->settings(['limit' => ['required', 'integer', 'min:1']])->defaults(['tone' => 'calm']))
        ->add(WidgetDefinition::make('app.slow')->label('Slow')->lazy()->resolve(fn (array $settings): array => ['late' => true]));

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'is_default' => true,
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);

    $this->orders = $this->dashboard->widgets()->create(['widget_key' => 'app.orders', 'settings' => ['range' => 'month']]);
});

function dashboardToolsShare(DashboardModel $dashboard, User $with, SharePermission $permission): DashboardShareModel
{
    return DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => $with->name,
    ]);
}

describe('the read tools send what their routes send', function (): void {
    it('sends the default dashboard', function (): void {
        $http = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.default'))->assertOk()->json();

        expect(McpCall::ok(DashboardsDefaultTool::class))->toBe($http)
            ->and($http['data']['uuid'])->toBe($this->dashboard->uuid);
    });

    it('sends the dashboard list', function (): void {
        DashboardModel::query()->create(['name' => 'Global', 'is_global' => true]);

        $http = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertOk()->json();

        expect(McpCall::ok(DashboardsIndexTool::class))->toBe($http)
            ->and($http['data'])->toHaveCount(2);
    });

    it('sends one dashboard with its placements, their data and its abilities', function (): void {
        $http = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertOk()->json();

        expect(McpCall::ok(DashboardsShowTool::class, ['dashboard' => $this->dashboard->uuid]))->toBe($http)
            ->and($http['data']['widgets'][0]['data'])->toBe(['count' => 3])
            ->and($http['meta']['abilities'])->toBe(['update' => true, 'delete' => true, 'share' => true, 'clone' => true]);
    });

    it('sends a dashboard shared with the user as a viewer sees it', function (): void {
        dashboardToolsShare($this->dashboard, $this->bob, SharePermission::View);

        $http = $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertOk()->json();

        expect(McpCall::ok(DashboardsShowTool::class, ['dashboard' => $this->dashboard->uuid]))->toBe($http)
            ->and($http['data']['permission'])->toBe('view');
    });

    it('sends one lazy placement with its data', function (): void {
        $slow = $this->dashboard->widgets()->create(['widget_key' => 'app.slow']);

        $http = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.widgets.show', [$this->dashboard, $slow]))->assertOk()->json();

        expect(McpCall::ok(DashboardsWidgetsShowTool::class, ['dashboard' => $this->dashboard->uuid, 'widget' => $slow->uuid]))->toBe($http)
            ->and($http['data']['data'])->toBe(['late' => true]);
    });
});

describe('the write tools act as their routes do', function (): void {
    it('creates a dashboard owned by the user', function (): void {
        $this->actingAs($this->ann);

        $created = McpCall::ok(DashboardsStoreTool::class, ['name' => 'Sales']);

        $dashboard = DashboardModel::query()->where('uuid', $created['data']['uuid'])->sole();

        expect($dashboard->isOwnedBy($this->ann))->toBeTrue()
            ->and($created)->toBe($this->getJson(route('atrium.dashboards.show', $dashboard))->assertOk()->json());
    });

    it('updates a dashboard and moves its version on', function (): void {
        $this->actingAs($this->ann);

        $updated = McpCall::ok(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => 'Operations', 'version' => 1]);

        expect($updated['data']['name'])->toBe('Operations')
            ->and($updated['data']['version'])->toBe(2)
            ->and($updated)->toBe($this->getJson(route('atrium.dashboards.show', $this->dashboard))->assertOk()->json());
    });

    it('lays a dashboard out, storing settings as given', function (): void {
        $this->actingAs($this->ann);

        $saved = McpCall::ok(DashboardsLayoutTool::class, [
            'dashboard' => $this->dashboard->uuid,
            'version' => 1,
            'widgets' => [
                ['uuid' => $this->orders->uuid, 'widget_key' => 'app.orders', 'grid_width' => 8],
                ['widget_key' => 'app.feed', 'settings' => ['limit' => 5]],
            ],
        ]);

        $feed = $this->dashboard->widgets()->where('widget_key', 'app.feed')->sole();

        expect($saved['data']['widgets'])->toHaveCount(2)
            ->and($saved['data']['widgets'][1]['settings'])->toBe(['tone' => 'calm', 'limit' => 5])
            ->and($feed->settings)->toBe(['limit' => 5])
            ->and($this->orders->fresh()?->grid_width)->toBe(8)
            ->and($saved)->toBe($this->getJson(route('atrium.dashboards.show', $this->dashboard))->assertOk()->json());
    });

    it('drops placements of widgets the user may not place, as the route does', function (): void {
        $this->actingAs($this->ann);

        McpCall::ok(DashboardsLayoutTool::class, [
            'dashboard' => $this->dashboard->uuid,
            'version' => 1,
            'widgets' => [['widget_key' => 'app.uninstalled'], ['widget_key' => 'app.orders']],
        ]);

        expect($this->dashboard->widgets()->pluck('widget_key')->all())->toBe(['app.orders']);
    });

    it('keeps the owner\'s placement of a widget an edit share may not use, as the route does', function (): void {
        app(WidgetRegistry::class)->add(WidgetDefinition::make('app.ann-only')
            ->authorize(fn (Request $request): bool => $request->user()?->email === 'ann@example.com'));

        $private = $this->dashboard->widgets()->create(['widget_key' => 'app.ann-only', 'grid_row' => 2, 'settings' => ['token' => 'ann-secret']]);

        dashboardToolsShare($this->dashboard, $this->bob, SharePermission::Edit);

        $this->actingAs($this->bob);

        McpCall::ok(DashboardsLayoutTool::class, [
            'dashboard' => $this->dashboard->uuid,
            'version' => 1,
            'widgets' => [['uuid' => $private->uuid, 'widget_key' => 'app.orders', 'grid_row' => 7, 'settings' => []]],
        ]);

        expect($private->fresh()?->grid_row)->toBe(2)
            ->and($private->fresh()?->settings)->toBe(['token' => 'ann-secret'])
            ->and($this->orders->fresh())->toBeNull();
    });

    it('clones a dashboard the user can see into one of their own', function (): void {
        dashboardToolsShare($this->dashboard, $this->bob, SharePermission::View);

        $this->actingAs($this->bob);

        $copy = McpCall::ok(DashboardsCloneTool::class, ['dashboard' => $this->dashboard->uuid]);

        $clone = DashboardModel::query()->where('uuid', $copy['data']['uuid'])->sole();

        expect($copy['data']['name'])->toBe('Ops (copy)')
            ->and($copy['data']['permission'])->toBe('owner')
            ->and($clone->isOwnedBy($this->bob))->toBeTrue()
            ->and($clone->widgets()->pluck('widget_key')->all())->toBe(['app.orders'])
            ->and($copy)->toBe($this->getJson(route('atrium.dashboards.show', $clone))->assertOk()->json());
    });

    it('deletes a dashboard', function (): void {
        $this->actingAs($this->ann);

        $result = McpCall::tool(DashboardsDestroyTool::class, ['dashboard' => $this->dashboard->uuid]);

        expect($result['isError'])->toBeFalse()
            ->and($result['structured'])->toBeNull()
            ->and(DashboardModel::query()->whereKey($this->dashboard->id)->exists())->toBeFalse();
    });
});

describe('the tools refuse what the routes refuse', function (): void {
    it('answers forbidden when the viewAtrium gate refuses, as the route answers 403', function (): void {
        Gate::define('viewAtrium', fn ($user = null): bool => false);

        $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertForbidden();

        McpCall::fails(DashboardsIndexTool::class, [], 'forbidden');
        McpCall::fails(DashboardsShowTool::class, ['dashboard' => $this->dashboard->uuid], 'forbidden');
    });

    it('answers forbidden to a guest, whom the route refuses', function (): void {
        $this->getJson(route('atrium.dashboards.index'))->assertUnauthorized();

        McpCall::fails(DashboardsIndexTool::class, [], 'forbidden');
    });

    it('answers not_found for a dashboard the user cannot see, as the route answers 404', function (): void {
        $this->actingAs($this->bob)->getJson(route('atrium.dashboards.show', $this->dashboard))->assertNotFound();

        McpCall::fails(DashboardsShowTool::class, ['dashboard' => $this->dashboard->uuid], 'not_found');
        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => 'Mine', 'version' => 1], 'not_found');
        McpCall::fails(DashboardsCloneTool::class, ['dashboard' => $this->dashboard->uuid], 'not_found');
        McpCall::fails(DashboardsDestroyTool::class, ['dashboard' => $this->dashboard->uuid], 'not_found');
    });

    it('answers not_found for an unknown dashboard or placement', function (): void {
        $this->actingAs($this->ann);

        McpCall::fails(DashboardsShowTool::class, ['dashboard' => (string) Str::uuid()], 'not_found');
        McpCall::fails(DashboardsShowTool::class, ['dashboard' => 'not-a-uuid'], 'not_found');
        McpCall::fails(DashboardsWidgetsShowTool::class, ['dashboard' => $this->dashboard->uuid, 'widget' => (string) Str::uuid()], 'not_found');
    });

    it('answers not_found when there is no dashboard to open, as the route answers 404', function (): void {
        $this->actingAs($this->bob)->getJson(route('atrium.dashboards.default'))->assertNotFound();

        McpCall::fails(DashboardsDefaultTool::class, [], 'not_found');
    });

    it('answers not_found for a placement on another dashboard', function (): void {
        $other = DashboardModel::query()->create(['name' => 'Other', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);

        $this->actingAs($this->ann)->getJson(route('atrium.dashboards.widgets.show', [$other, $this->orders]))->assertNotFound();

        McpCall::fails(DashboardsWidgetsShowTool::class, ['dashboard' => $other->uuid, 'widget' => $this->orders->uuid], 'not_found');
    });

    it('answers forbidden to a viewer who changes the dashboard, as the route answers 403', function (): void {
        dashboardToolsShare($this->dashboard, $this->bob, SharePermission::View);

        $this->actingAs($this->bob)
            ->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Mine', 'version' => 1])
            ->assertForbidden();

        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => 'Mine', 'version' => 1], 'forbidden');
        McpCall::fails(DashboardsLayoutTool::class, ['dashboard' => $this->dashboard->uuid, 'version' => 1, 'widgets' => []], 'forbidden');
        McpCall::fails(DashboardsDestroyTool::class, ['dashboard' => $this->dashboard->uuid], 'forbidden');

        expect($this->dashboard->fresh()?->name)->toBe('Ops');
    });

    it('answers forbidden to a global dashboard without the manage-global ability', function (): void {
        $this->actingAs($this->ann)->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])->assertForbidden();

        McpCall::fails(DashboardsStoreTool::class, ['name' => 'Everyone', 'is_global' => true], 'forbidden');
        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'is_global' => true, 'version' => 1], 'forbidden');
    });

    it('answers validation keyed by field for input the Data rules refuse', function (): void {
        $this->actingAs($this->ann)->postJson(route('atrium.dashboards.store'), [])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        McpCall::fails(DashboardsStoreTool::class, [], 'validation', ['name']);
        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => ''], 'validation', ['name', 'version']);
        McpCall::fails(DashboardsCloneTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => str_repeat('x', 256)], 'validation', ['name']);
    });

    it('answers validation keyed is_default to an edit share changing the owner\'s default flag, as the route answers 422', function (): void {
        dashboardToolsShare($this->dashboard, $this->bob, SharePermission::Edit);

        $this->actingAs($this->bob)
            ->putJson(route('atrium.dashboards.update', $this->dashboard), ['is_default' => false, 'version' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'is_default' => false, 'version' => 1], 'validation', ['is_default']);

        expect($this->dashboard->fresh()?->is_default)->toBeTrue()
            ->and($this->dashboard->fresh()?->version)->toBe(1);
    });

    it('answers validation keyed by placement for settings the widget refuses', function (): void {
        $input = ['version' => 1, 'widgets' => [['widget_key' => 'app.feed', 'settings' => ['limit' => 0]]]];

        $this->actingAs($this->ann)
            ->putJson(route('atrium.dashboards.layout', $this->dashboard), $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['widgets.0.settings.limit']);

        $error = McpCall::fails(DashboardsLayoutTool::class, ['dashboard' => $this->dashboard->uuid, ...$input], 'validation', ['widgets.0.settings.limit']);

        expect($error['errors']['widgets.0.settings.limit'])->toBeArray()->not->toBeEmpty()
            ->and($this->dashboard->widgets()->pluck('widget_key')->all())->toBe(['app.orders']);
    });

    it('answers conflict for a change made from a stale version, as the route answers 409', function (): void {
        DashboardModel::query()->whereKey($this->dashboard->id)->update(['version' => 3]);

        $this->actingAs($this->ann)
            ->putJson(route('atrium.dashboards.update', $this->dashboard), ['name' => 'Late', 'version' => 1])
            ->assertConflict();

        McpCall::fails(DashboardsUpdateTool::class, ['dashboard' => $this->dashboard->uuid, 'name' => 'Late', 'version' => 1], 'conflict');
        McpCall::fails(DashboardsLayoutTool::class, ['dashboard' => $this->dashboard->uuid, 'version' => 1, 'widgets' => []], 'conflict');

        expect($this->dashboard->fresh()?->name)->toBe('Ops');
    });
});
