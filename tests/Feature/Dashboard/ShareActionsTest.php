<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\ShareDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UnshareDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardShareAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\ShareDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardShareData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSharedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareUpdatedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareUpdatingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSharingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUnsharedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardUnsharingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Tests\Fixtures\Team;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

/**
 * Share data as trusted code builds it.
 */
function shareActionsData(User $with, SharePermission $permission = SharePermission::View, string $label = 'Bob from sales'): ShareDashboardData
{
    return new ShareDashboardData('user', (string) $with->getKey(), $permission, $label);
}

function shareActionsShare(DashboardModel $dashboard, ShareDashboardData $data): DashboardShareModel
{
    return app(ShareDashboardAction::class)->execute($dashboard, $data);
}

/**
 * The fields a call is refused on, keyed as a ValidationException keys them.
 *
 * @return list<string>
 */
function shareActionsErrorKeys(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

it('shares a dashboard with an audience, storing the typed label and the permission', function (): void {
    $share = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::Edit, 'Bob (finance)'));

    expect($share->wasRecentlyCreated)->toBeTrue()
        ->and($share->dashboard_id)->toBe($this->dashboard->id)
        ->and($share->audience_type)->toBe('user')
        ->and($share->audience_id)->toBe((string) $this->bob->getKey())
        ->and($share->permission)->toBe(SharePermission::Edit)
        ->and($share->label)->toBe('Bob (finance)')
        ->and($share->uuid)->toBeString()->not->toBeEmpty();

    // The label is what was typed, never the audience's name (D-003).
    expect($share->label)->not->toBe($this->bob->name);
});

it('upserts the permission and the label of an existing pair, with no duplicate row', function (): void {
    $first = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::View, 'Bob'));
    $second = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::Edit, 'Robert'));

    expect($second->wasRecentlyCreated)->toBeFalse()
        ->and($second->uuid)->toBe($first->uuid)
        ->and(DashboardShareModel::query()->count())->toBe(1);

    $stored = DashboardShareModel::query()->sole();

    expect($stored->permission)->toBe(SharePermission::Edit)
        ->and($stored->label)->toBe('Robert');
});

it('keeps one share per pair on each dashboard, and another dashboard gets its own', function (): void {
    $other = DashboardModel::query()->create(['name' => 'Other', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);

    shareActionsShare($this->dashboard, shareActionsData($this->bob));
    $created = shareActionsShare($other, shareActionsData($this->bob));

    expect($created->wasRecentlyCreated)->toBeTrue()
        ->and(DashboardShareModel::query()->count())->toBe(2);
});

it('shares with any declared audience type', function (): void {
    Team::migrate();
    config()->set('atrium.audiences.types', ['user' => User::class, 'team' => Team::class]);
    $team = Team::query()->create(['name' => 'Ops']);

    $share = shareActionsShare($this->dashboard, new ShareDashboardData('team', (string) $team->getKey(), SharePermission::View, 'Ops team'));

    expect($share->audience_type)->toBe('team')
        ->and($share->audience_id)->toBe((string) $team->getKey());
});

it('refuses bad share input, keyed by the field at fault', function (array $input, string $field): void {
    $input = [
        'audience_type' => 'user',
        'audience_id' => (string) $this->bob->getKey(),
        'permission' => 'view',
        'label' => 'Bob',
        ...$input,
    ];

    expect(shareActionsErrorKeys(fn () => ShareDashboardData::from($input)))->toContain($field);
})->with([
    'an unknown alias' => [['audience_type' => 'planet'], 'audience_type'],
    'a missing alias' => [['audience_type' => null], 'audience_type'],
    'an invalid permission' => [['permission' => 'admin'], 'permission'],
    'a missing label' => [['label' => null], 'label'],
    'a non-string label' => [['label' => ['Bob']], 'label'],
    'a missing audience id' => [['audience_id' => null], 'audience_id'],
]);

it('refuses an audience id with no matching audience model, keyed audience_id', function (): void {
    $keys = shareActionsErrorKeys(fn () => shareActionsShare($this->dashboard, new ShareDashboardData('user', '99999', SharePermission::View, 'Nobody')));

    expect($keys)->toBe(['audience_id'])
        ->and(DashboardShareModel::query()->count())->toBe(0);
});

it('refuses a non-numeric id for an integer-keyed audience, keyed audience_id', function (): void {
    $keys = shareActionsErrorKeys(fn () => shareActionsShare($this->dashboard, new ShareDashboardData('user', 'not-a-key', SharePermission::View, 'Nobody')));

    expect($keys)->toBe(['audience_id']);
});

it('refuses sharing a dashboard with its own owner, keyed audience_id', function (): void {
    $keys = shareActionsErrorKeys(fn () => shareActionsShare($this->dashboard, shareActionsData($this->ann)));

    expect($keys)->toBe(['audience_id'])
        ->and(DashboardShareModel::query()->count())->toBe(0);
});

it('refuses sharing a global dashboard, keyed dashboard', function (): void {
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);

    $keys = shareActionsErrorKeys(fn () => shareActionsShare($global, shareActionsData($this->bob)));

    expect($keys)->toBe(['dashboard'])
        ->and(DashboardShareModel::query()->count())->toBe(0);
});

it('updates the permission and the label of one share', function (): void {
    $share = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::View, 'Bob'));

    $updated = app(UpdateDashboardShareAction::class)->execute($share, new UpdateDashboardShareData(permission: SharePermission::Edit, label: 'Robert'));

    expect($updated->permission)->toBe(SharePermission::Edit)
        ->and($updated->label)->toBe('Robert')
        ->and($updated->uuid)->toBe($share->uuid)
        ->and($updated->audience_id)->toBe((string) $this->bob->getKey());
});

it('changes only the fields an update gives', function (): void {
    $share = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::View, 'Bob'));

    app(UpdateDashboardShareAction::class)->execute($share, new UpdateDashboardShareData(label: 'Robert'));

    $stored = DashboardShareModel::query()->sole();

    expect($stored->label)->toBe('Robert')
        ->and($stored->permission)->toBe(SharePermission::View);
});

it('refuses a bad update, keyed by the field at fault', function (array $input, string $field): void {
    expect(shareActionsErrorKeys(fn () => UpdateDashboardShareData::from($input)))->toContain($field);
})->with([
    'a non-string label' => [['label' => 42], 'label'],
    'an empty label' => [['label' => ''], 'label'],
    'a null label' => [['label' => null], 'label'],
    'an invalid permission' => [['permission' => 'owner'], 'permission'],
]);

it('unshares: deletes the one share', function (): void {
    $share = shareActionsShare($this->dashboard, shareActionsData($this->bob));

    app(UnshareDashboardAction::class)->execute($share);

    expect(DashboardShareModel::query()->count())->toBe(0)
        ->and($this->dashboard->fresh())->not->toBeNull();
});

it('lets only the owner list, change or remove shares, never an editor or a viewer', function (): void {
    $carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);

    $edit = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::Edit));
    $view = shareActionsShare($this->dashboard, shareActionsData($carl, SharePermission::View));

    expect($this->ann->can('update', $edit))->toBeTrue()
        ->and($this->ann->can('delete', $view))->toBeTrue()
        ->and($this->ann->can('viewAny', [DashboardShareModel::class, $this->dashboard]))->toBeTrue()
        ->and($this->bob->can('update', $edit))->toBeFalse()
        ->and($this->bob->can('delete', $edit))->toBeFalse()
        ->and($this->bob->can('create', [DashboardShareModel::class, $this->dashboard]))->toBeFalse()
        ->and($this->bob->can('viewAny', [DashboardShareModel::class, $this->dashboard]))->toBeFalse()
        ->and($carl->can('update', $view))->toBeFalse()
        ->and($carl->can('delete', $view))->toBeFalse();
});

it('lets the manage-global ability stand in for the owner of a global dashboard\'s shares', function (): void {
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);

    expect($this->ann->can('create', [DashboardShareModel::class, $global]))->toBeFalse();

    Gate::define('manageAtriumGlobalDashboards', fn (User $user): bool => $user->is($this->ann));

    expect($this->ann->can('create', [DashboardShareModel::class, $global]))->toBeTrue();
});

it('fires the action event pairs with the input and the result', function (): void {
    Event::fake([
        DashboardSharingActionEvent::class, DashboardSharedActionEvent::class,
        DashboardShareUpdatingActionEvent::class, DashboardShareUpdatedActionEvent::class,
        DashboardUnsharingActionEvent::class, DashboardUnsharedActionEvent::class,
    ]);

    $share = shareActionsShare($this->dashboard, shareActionsData($this->bob, SharePermission::View, 'Bob'));
    app(UpdateDashboardShareAction::class)->execute($share, new UpdateDashboardShareData(label: 'Robert'));
    app(UnshareDashboardAction::class)->execute($share);

    Event::assertDispatched(
        DashboardSharingActionEvent::class,
        fn (DashboardSharingActionEvent $event): bool => $event->dashboard->is($this->dashboard) && $event->data->label === 'Bob',
    );
    Event::assertDispatched(DashboardSharedActionEvent::class, fn (DashboardSharedActionEvent $event): bool => $event->share->is($share));
    Event::assertDispatched(
        DashboardShareUpdatingActionEvent::class,
        fn (DashboardShareUpdatingActionEvent $event): bool => $event->share->is($share) && $event->data->toArray() === ['label' => 'Robert'],
    );
    Event::assertDispatched(DashboardShareUpdatedActionEvent::class, fn (DashboardShareUpdatedActionEvent $event): bool => $event->share->label === 'Robert');
    Event::assertDispatched(DashboardUnsharingActionEvent::class, fn (DashboardUnsharingActionEvent $event): bool => $event->share->is($share));
    Event::assertDispatched(DashboardUnsharedActionEvent::class, fn (DashboardUnsharedActionEvent $event): bool => $event->share->uuid === $share->uuid);
});

it('fires the starting event and no finished event when a share is refused', function (): void {
    Event::fake([DashboardSharingActionEvent::class, DashboardSharedActionEvent::class]);

    shareActionsErrorKeys(fn () => shareActionsShare($this->dashboard, shareActionsData($this->ann)));

    Event::assertDispatched(DashboardSharingActionEvent::class);
    Event::assertNotDispatched(DashboardSharedActionEvent::class);
});
