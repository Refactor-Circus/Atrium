<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Support\Authorization\AtriumAbilities;
use RefactorCircus\Atrium\Support\Authorization\AtriumHistory;
use RefactorCircus\Keen\Keen;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\App\Models\User;

/*
 * Atrium's history, served by Keen at `GET atrium/api/history`
 * (`atrium.history.index`), follows Atrium's own rule (v3 D-002): the whole
 * history needs `atrium.audit.view`, one dashboard's history that
 * dashboard's `view` policy, and a dashboard that is gone `viewAny`.
 */

beforeEach(function (): void {
    // Outside local, so the route's Authorize asks for `atrium.view`.
    $this->withEnvironment('production');

    $this->permissions = FakePermissions::install();

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    $this->permissions->grant($this->ann, AtriumAbilities::VIEW)->grant($this->bob, AtriumAbilities::VIEW);
});

/**
 * The query naming one dashboard's history.
 *
 * @return array{subject_type: string, subject_id: string}
 */
function historyPermissionSubject(DashboardModel $dashboard): array
{
    return ['subject_type' => $dashboard->getMorphClass(), 'subject_id' => (string) $dashboard->getKey()];
}

function historyPermissionDashboard(User $owner): DashboardModel
{
    return DashboardModel::query()->create([
        'name' => 'Mine',
        'owner_type' => $owner->getMorphClass(),
        'owner_id' => $owner->getKey(),
    ]);
}

it('registers Atrium\'s history rule with Keen', function (): void {
    expect(app(Keen::class)->decidesHistory('atrium'))->toBeTrue();
});

it('answers a guest with 401', function (): void {
    $this->getJson(route('atrium.history.index'))->assertUnauthorized();
});

it('refuses the whole history to a user without atrium.audit.view', function (): void {
    $this->actingAs($this->ann)->getJson(route('atrium.history.index'))->assertForbidden();
});

it('serves the whole history to a user with atrium.audit.view', function (): void {
    $this->permissions->grant($this->ann, AtriumAbilities::AUDIT_VIEW);

    $this->actingAs($this->ann)
        ->getJson(route('atrium.history.index'))
        ->assertOk()
        ->assertJsonStructure(['data', 'next_cursor']);
});

it('serves the whole history to a user the Gate grants atrium.audit.view', function (): void {
    Gate::define(AtriumAbilities::AUDIT_VIEW, fn (User $user): bool => $user->is($this->ann));

    $this->actingAs($this->ann)->getJson(route('atrium.history.index'))->assertOk();
    $this->actingAs($this->bob)->getJson(route('atrium.history.index'))->assertForbidden();
});

it('serves the whole history to every signed-in user while Atrium\'s authorization is off', function (): void {
    config(['atrium.authorization.enabled' => false]);

    $this->actingAs($this->ann)->getJson(route('atrium.history.index'))->assertOk();
});

it('serves one dashboard\'s history to its owner and refuses it to a stranger', function (): void {
    $dashboard = historyPermissionDashboard($this->ann);

    $this->actingAs($this->ann)->getJson(route('atrium.history.index', historyPermissionSubject($dashboard)))->assertOk();
    $this->actingAs($this->bob)->getJson(route('atrium.history.index', historyPermissionSubject($dashboard)))->assertForbidden();
});

it('asks viewAny about a dashboard that is gone', function (): void {
    $dashboard = historyPermissionDashboard($this->ann);
    $subject = historyPermissionSubject($dashboard);
    $dashboard->delete();

    // The bundled policy lets every user list dashboards.
    $this->actingAs($this->bob)->getJson(route('atrium.history.index', $subject))->assertOk();

    Gate::policy(DashboardModel::class, HistoryPermissionNoListingPolicy::class);

    $this->actingAs($this->bob)->getJson(route('atrium.history.index', $subject))->assertForbidden();
});

it('refuses a guest whatever the subject, even with authorization off', function (): void {
    config(['atrium.authorization.enabled' => false]);

    expect(AtriumHistory::allows(null, null))->toBeFalse()
        ->and(AtriumHistory::allows(null, historyPermissionDashboard($this->ann)))->toBeFalse()
        ->and(AtriumHistory::allows(null, DashboardModel::class))->toBeFalse();
});

final class HistoryPermissionNoListingPolicy
{
    public function viewAny(Model $user): bool
    {
        return false;
    }
}
