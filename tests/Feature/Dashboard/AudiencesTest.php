<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as AuthUser;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Exceptions\InvalidAudienceException;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\Audiences;
use RefactorCircus\Atrium\Domains\Dashboard\Support\AudienceTypes;
use RefactorCircus\Atrium\Domains\Dashboard\Support\UserAudienceResolver;
use RefactorCircus\Atrium\Tests\Fixtures\Team;
use RefactorCircus\Atrium\Tests\Fixtures\TeamAudienceResolver;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    TeamAudienceResolver::$calls = 0;
});

/**
 * Switch the audiences to users and teams, resolved by the Team fixture.
 */
function audiencesUseTeams(): void
{
    Team::migrate();

    config()->set('atrium.audiences.types', ['user' => User::class, 'team' => Team::class]);
    config()->set('atrium.audiences.resolver', TeamAudienceResolver::class);

    app()->forgetScopedInstances();
}

function audiencesOwned(User $owner, string $name = 'Mine'): DashboardModel
{
    return DashboardModel::query()->create(['name' => $name, 'owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()]);
}

it('maps the user alias to the default auth provider model by default', function (): void {
    $provider = config('auth.providers.'.config('auth.guards.'.config('auth.defaults.guard').'.provider').'.model');

    expect(config('atrium.audiences.types'))->toBe(['user' => null])
        ->and(is_a($provider, AuthUser::class, true))->toBeTrue()
        ->and(app(AudienceTypes::class)->all())->toBe(['user' => $provider])
        ->and(app(AudienceTypes::class)->aliasFor($this->ann))->toBe('user');
});

it('binds the resolver from the config in register()', function (): void {
    expect(app(ResolvesAudiences::class))->toBeInstanceOf(UserAudienceResolver::class);

    config()->set('atrium.audiences.resolver', TeamAudienceResolver::class);

    expect(app(ResolvesAudiences::class))->toBeInstanceOf(TeamAudienceResolver::class);
});

it('returns only the user from the default resolver, with string keys', function (): void {
    expect(app(ResolvesAudiences::class)->audiences($this->ann))->toBe(['user' => [$this->ann->getKey()]])
        ->and(app(Audiences::class)->of($this->ann))->toBe(['user' => [(string) $this->ann->getKey()]])
        ->and(app(Audiences::class)->of(null))->toBe([]);
});

it('memoizes the audiences in a scoped service, not a singleton', function (): void {
    audiencesUseTeams();

    $audiences = app(Audiences::class);

    expect(app()->isShared(Audiences::class))->toBeTrue()
        ->and(app(Audiences::class))->toBe($audiences);

    $audiences->of($this->ann);
    $audiences->of($this->ann);

    expect(TeamAudienceResolver::$calls)->toBe(1);

    // A new scope, as Octane starts for each request, asks again.
    app()->forgetScopedInstances();

    expect(app(Audiences::class))->not->toBe($audiences);

    app(Audiences::class)->of($this->ann);

    expect(TeamAudienceResolver::$calls)->toBe(2);
});

it('calls the resolver once for many policy checks in one request', function (): void {
    audiencesUseTeams();

    $dashboards = collect(range(1, 5))->map(fn (int $n): DashboardModel => audiencesOwned($this->bob, 'Board '.$n));

    foreach ($dashboards as $dashboard) {
        DashboardShareModel::query()->create([
            'dashboard_id' => $dashboard->id,
            'audience_type' => 'user',
            'audience_id' => (string) $this->ann->getKey(),
            'permission' => SharePermission::View,
            'label' => 'Ann',
        ]);
    }

    $this->actingAs($this->ann)->getJson(route('atrium.dashboards.index'))->assertOk()->assertJsonCount(5, 'data');

    expect(TeamAudienceResolver::$calls)->toBe(1);
});

it('applies team shares through a host resolver', function (): void {
    audiencesUseTeams();

    $team = Team::query()->create(['name' => 'Ops']);
    $team->members()->attach($this->ann->getKey());

    $dashboard = audiencesOwned($this->bob, 'Ops board');

    DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'team',
        'audience_id' => (string) $team->getKey(),
        'permission' => SharePermission::Edit,
        'label' => 'The ops team',
    ]);

    $carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    expect(app(Audiences::class)->of($this->ann))->toBe(['user' => [(string) $this->ann->getKey()], 'team' => [(string) $team->getKey()]])
        ->and(DashboardModel::query()->visibleTo($this->ann)->pluck('name')->all())->toBe(['Ops board'])
        ->and($this->ann->can('view', $dashboard))->toBeTrue()
        ->and($this->ann->can('update', $dashboard))->toBeTrue()
        ->and($this->ann->can('delete', $dashboard))->toBeFalse()
        ->and(DashboardModel::query()->visibleTo($carl)->count())->toBe(0)
        ->and($carl->can('view', $dashboard))->toBeFalse();

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $dashboard))
        ->assertOk()
        ->assertJsonPath('data.permission', 'edit')
        ->assertJsonPath('data.owned', false);
});

it('explains a default guard whose provider is not Eloquent, on first use', function (): void {
    config()->set('auth.providers.users', ['driver' => 'database', 'table' => 'users']);
    app()->forgetScopedInstances();

    expect(fn () => app(AudienceTypes::class)->all())
        ->toThrow(InvalidAudienceException::class, 'atrium.audiences.types.user');

    expect(fn () => app(Audiences::class)->of($this->ann))
        ->toThrow(InvalidAudienceException::class, 'not Eloquent');
});

it('explains a default guard whose provider has no model', function (): void {
    config()->set('auth.providers.users', ['driver' => 'eloquent', 'model' => null]);

    expect(fn () => app(AudienceTypes::class)->all())
        ->toThrow(InvalidAudienceException::class, 'atrium.audiences.types.user');
});

it('refuses a resolver that does not implement the contract', function (): void {
    config()->set('atrium.audiences.resolver', Team::class);

    expect(fn () => app(ResolvesAudiences::class))->toThrow(InvalidAudienceException::class, ResolvesAudiences::class);
});

it('removes an audience\'s shares when the audience is deleted', function (): void {
    $mine = audiencesOwned($this->ann);
    $theirs = audiencesOwned($this->bob, 'Theirs');

    $carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    foreach ([$mine, $theirs] as $dashboard) {
        DashboardShareModel::query()->create([
            'dashboard_id' => $dashboard->id,
            'audience_type' => 'user',
            'audience_id' => (string) $carl->getKey(),
            'permission' => SharePermission::View,
            'label' => 'Carl',
        ]);
    }

    DashboardShareModel::query()->create([
        'dashboard_id' => $mine->id,
        'audience_type' => 'user',
        'audience_id' => (string) $this->bob->getKey(),
        'permission' => SharePermission::Edit,
        'label' => 'Bob',
    ]);

    $carl->delete();

    expect(DashboardShareModel::query()->pluck('label')->all())->toBe(['Bob']);
});
