<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardShareCreatedEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardSharePolicy;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create(['name' => 'Mine', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
});

function shareModelFor(DashboardModel $dashboard, User $with, SharePermission $permission = SharePermission::View): DashboardShareModel
{
    return DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $with->getKey(),
        'permission' => $permission,
        'label' => 'Bob from sales',
    ]);
}

it('fires an event for every lifecycle hook of a share', function (): void {
    /** @var ArrayObject<int, ModelLifecycleEvent> $seen */
    $seen = new ArrayObject;

    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use ($seen): void {
        $seen->append($event);
    });

    $share = shareModelFor($this->dashboard, $this->bob);
    $share->update(['permission' => SharePermission::Edit]);
    DashboardShareModel::query()->find($share->id);
    $share->replicate();
    $share->delete();

    $hooks = collect($seen)
        ->filter(fn (ModelLifecycleEvent $event): bool => $event->model() instanceof DashboardShareModel)
        ->map(fn (ModelLifecycleEvent $event): string => $event->hook())
        ->unique()
        ->values()
        ->all();

    expect($hooks)->toEqualCanonicalizing([
        'retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating',
    ]);
});

it('carries the share as a typed property', function (): void {
    Event::fake([DashboardShareCreatedEvent::class]);

    $share = shareModelFor($this->dashboard, $this->bob);

    Event::assertDispatched(DashboardShareCreatedEvent::class, fn (DashboardShareCreatedEvent $event): bool => $event->share->is($share) && $event->model() === $event->share);
});

it('stores the audience by alias and key, the permission as an enum and the typed label', function (): void {
    $share = shareModelFor($this->dashboard, $this->bob, SharePermission::Edit)->fresh();

    expect(Str::isUuid((string) $share?->uuid))->toBeTrue()
        ->and($share?->audience_type)->toBe('user')
        ->and($share?->audience_id)->toBe((string) $this->bob->getKey())
        ->and($share?->permission)->toBe(SharePermission::Edit)
        ->and($share?->label)->toBe('Bob from sales')
        ->and($share?->dashboard?->is($this->dashboard))->toBeTrue()
        ->and($this->dashboard->shares()->pluck('uuid')->all())->toBe([$share?->uuid]);
});

it('stores shares under the atrium.dashboard_share morph alias', function (): void {
    expect(new DashboardShareModel()->getMorphClass())->toBe('atrium.dashboard_share');
});

it('ranks edit above view', function (): void {
    expect(SharePermission::Edit->allows(SharePermission::View))->toBeTrue()
        ->and(SharePermission::View->allows(SharePermission::Edit))->toBeFalse()
        ->and(SharePermission::strongest([SharePermission::View, SharePermission::Edit]))->toBe(SharePermission::Edit)
        ->and(SharePermission::strongest([]))->toBeNull()
        ->and(array_column(SharePermission::cases(), 'value'))->toBe(['view', 'edit']);
});

it('registers a share policy that leaves shares to whoever may share the dashboard', function (): void {
    app()->detectEnvironment(fn (): string => 'local');

    $share = shareModelFor($this->dashboard, $this->bob, SharePermission::Edit);

    expect(Gate::getPolicyFor(DashboardShareModel::class))->toBeInstanceOf(DashboardSharePolicy::class)
        ->and($this->ann->can('viewAny', [DashboardShareModel::class, $this->dashboard]))->toBeTrue()
        ->and($this->ann->can('create', [DashboardShareModel::class, $this->dashboard]))->toBeTrue()
        ->and($this->ann->can('update', $share))->toBeTrue()
        ->and($this->ann->can('delete', $share))->toBeTrue()
        // An edit share lets Bob change the dashboard, never its shares.
        ->and($this->bob->can('viewAny', [DashboardShareModel::class, $this->dashboard]))->toBeFalse()
        ->and($this->bob->can('create', [DashboardShareModel::class, $this->dashboard]))->toBeFalse()
        ->and($this->bob->can('update', $share))->toBeFalse()
        ->and($this->bob->can('delete', $share))->toBeFalse();
});
