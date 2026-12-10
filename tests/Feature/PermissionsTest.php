<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Access\Contracts\AtriumUser;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsIndexTool;
use RefactorCircus\Atrium\Support\Authorization\AtriumAbilities;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\FakeRoles;
use Workbench\App\Models\User;

/*
 * Atrium's permission set (D-019): `atrium.view` opens Atrium,
 * `atrium.dashboards.manage-global` manages global dashboards and
 * `atrium.audit.view` reads Atrium's whole history (v3 D-002), declared in
 * Keystone's `Abilities` for a role store to seed and grant, and answered
 * by the bound `Permissions`, the Gate, or the earlier gates an app still
 * defines.
 */

final class PermissionsAtriumUser extends User implements AtriumUser
{
    protected $table = 'users';

    public function canAccessAtrium(): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    $this->withEnvironment('production');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
});

it('declares every Atrium ability with a description and its default roles', function (): void {
    $abilities = app(Abilities::class)->all();

    expect(array_keys(AtriumAbilities::ABILITIES))->toBe(['atrium.view', 'atrium.dashboards.manage-global', 'atrium.audit.view'])
        ->and(AtriumAbilities::AUDIT_VIEW)->toBe('atrium.audit.view');

    foreach (AtriumAbilities::ABILITIES as $ability => $description) {
        expect($abilities)->toHaveKey($ability)
            ->and($abilities[$ability]['description'])->toBe($description)->not->toBe('');
    }

    expect($abilities['atrium.view']['grantTo'])->toBe(['admin', 'member'])
        ->and($abilities['atrium.dashboards.manage-global']['grantTo'])->toBe([])
        ->and($abilities['atrium.audit.view']['grantTo'])->toBe(['admin'])
        ->and(AtriumAbilities::grantTo(AtriumAbilities::AUDIT_VIEW))->toBe(['admin'])
        ->and(config('atrium.gate'))->toBe(AtriumAbilities::VIEW)
        ->and(config('atrium.abilities.manage_global_dashboards'))->toBe(AtriumAbilities::MANAGE_GLOBAL_DASHBOARDS);
});

it('defines the abilities once, however often the provider boots', function (): void {
    AtriumAbilities::define(app(Abilities::class));

    expect(app(Abilities::class)->has('atrium.view'))->toBeTrue();
});

describe('atrium.view', function (): void {
    it('lets in a user the role store grants it to, and refuses one without it', function (): void {
        $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
        FakePermissions::install()->grant($this->ann, 'atrium.view');

        $this->actingAs($this->ann)->getJson(route('atrium.shell'))->assertOk();
        $this->actingAs($bob)->getJson(route('atrium.shell'))->assertForbidden();
    });

    it('lets a role holding it in, as a seeded member role would', function (): void {
        FakePermissions::install();
        FakeRoles::install()->define('member', ['atrium.view'])->assign($this->ann, 'member');

        $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertOk();
    });

    it('gives an installed role store the final word over the AtriumUser fallback', function (): void {
        FakePermissions::install();
        FakeRoles::install();
        $user = PermissionsAtriumUser::forceCreate(['name' => 'Cy', 'email' => 'cy@example.com', 'password' => bcrypt('x')]);

        $this->actingAs($user)->getJson(route('atrium.shell'))->assertForbidden();
    });

    it('asks the Gate when the app defines the ability there', function (bool $allowed, int $status): void {
        Gate::define('atrium.view', fn (User $user): bool => $allowed);

        $this->actingAs($this->ann)->getJson(route('atrium.shell'))->assertStatus($status);
    })->with([
        'allowed' => [true, 200],
        'refused' => [false, 403],
    ]);

    it('lets a Gate::before grant it without a role store', function (): void {
        Gate::before(fn (User $user, string $ability): ?bool => $ability === 'atrium.view' ? true : null);

        $this->actingAs($this->ann)->getJson(route('atrium.shell'))->assertOk();
    });

    it('still honours the v2.0 viewAtrium gate an app defines', function (bool $allowed, int $status): void {
        Gate::define('viewAtrium', fn (User $user): bool => $allowed);

        $this->actingAs($this->ann)->getJson(route('atrium.shell'))->assertStatus($status);
    })->with([
        'allowed' => [true, 200],
        'refused' => [false, 403],
    ]);

    it('makes the MCP tools refuse what the routes refuse', function (): void {
        $permissions = FakePermissions::install();

        $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertForbidden();
        McpCall::fails(DashboardsIndexTool::class, [], 'forbidden');

        $permissions->grant($this->ann, 'atrium.view');

        $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertOk();
        McpCall::ok(DashboardsIndexTool::class);
    });
});

describe('atrium.dashboards.manage-global', function (): void {
    beforeEach(function (): void {
        $this->permissions = FakePermissions::install()->grant($this->ann, 'atrium.view');
        $this->global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);
    });

    it('denies managing global dashboards without it, while everyone still views them', function (): void {
        expect($this->ann->can('manageGlobal', DashboardModel::class))->toBeFalse()
            ->and($this->ann->can('view', $this->global))->toBeTrue()
            ->and($this->ann->can('update', $this->global))->toBeFalse()
            ->and($this->ann->can('delete', $this->global))->toBeFalse()
            ->and($this->ann->can('share', $this->global))->toBeFalse();

        $this->actingAs($this->ann)->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])->assertForbidden();
    });

    it('lets a user the role store grants it to manage global dashboards', function (): void {
        $this->permissions->grant($this->ann, 'atrium.dashboards.manage-global');

        expect($this->ann->can('manageGlobal', DashboardModel::class))->toBeTrue()
            ->and($this->ann->can('update', $this->global))->toBeTrue()
            ->and($this->ann->can('delete', $this->global))->toBeTrue()
            ->and($this->ann->can('share', $this->global))->toBeTrue();

        $this->actingAs($this->ann)->postJson(route('atrium.dashboards.store'), ['name' => 'Everyone', 'is_global' => true])->assertCreated();
    });

    it('still honours the earlier manageAtriumGlobalDashboards gate an app defines', function (): void {
        Gate::define('manageAtriumGlobalDashboards', fn (User $user): bool => true);

        expect($this->ann->can('manageGlobal', DashboardModel::class))->toBeTrue()
            ->and($this->ann->can('update', $this->global))->toBeTrue();
    });

    it('keeps ownership deciding personal dashboards, with no ability of their own', function (): void {
        $bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
        $mine = DashboardModel::query()->create(['name' => 'Mine', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);

        expect($this->ann->can('create', DashboardModel::class))->toBeTrue()
            ->and($this->ann->can('update', $mine))->toBeTrue()
            ->and($this->ann->can('delete', $mine))->toBeTrue()
            ->and($bob->can('view', $mine))->toBeFalse()
            ->and($bob->can('update', $mine))->toBeFalse();
    });
});
