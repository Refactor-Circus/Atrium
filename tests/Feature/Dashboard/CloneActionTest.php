<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\CloneDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CloneDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardClonedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCloningActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardWidgetCreatingEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    app(WidgetRegistry::class)->add(WidgetDefinition::make('app.orders')->label('Orders')->resolve(fn (): array => []));

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
});

/**
 * Ann's dashboard with two placements, one of a widget no longer installed,
 * and a share with Bob.
 */
function cloneActionSource(User $owner, User $sharedWith, array $attributes = []): DashboardModel
{
    $dashboard = DashboardModel::query()->create([
        'name' => 'Ops',
        'owner_type' => $owner->getMorphClass(),
        'owner_id' => $owner->getKey(),
        'version' => 7,
        ...$attributes,
    ]);

    $dashboard->widgets()->create([
        'widget_key' => 'app.orders',
        'grid_row' => 1, 'grid_column' => 2, 'grid_width' => 6, 'grid_height' => 3,
        'settings' => ['limit' => 5],
        'sort' => 0,
    ]);

    $dashboard->widgets()->create([
        'widget_key' => 'gone.widget',
        'grid_row' => 4, 'grid_column' => 1, 'grid_width' => 12, 'grid_height' => 2,
        'settings' => ['kept' => ['as' => 'stored']],
        'sort' => 1,
    ]);

    DashboardShareModel::query()->create([
        'dashboard_id' => $dashboard->id,
        'audience_type' => 'user',
        'audience_id' => (string) $sharedWith->getKey(),
        'permission' => SharePermission::Edit,
        'label' => 'Bob',
    ]);

    return $dashboard;
}

function cloneActionRun(DashboardModel $dashboard, ?User $actor, CloneDashboardData $data = new CloneDashboardData): DashboardModel
{
    return app(CloneDashboardAction::class)->execute($dashboard, $data, $actor);
}

/**
 * What a placement looks like apart from its identity and its dashboard.
 *
 * @return array<string, mixed>
 */
function cloneActionPlacement(DashboardWidgetModel $placement): array
{
    return [
        'widget_key' => $placement->widget_key,
        'grid_row' => $placement->grid_row,
        'grid_column' => $placement->grid_column,
        'grid_width' => $placement->grid_width,
        'grid_height' => $placement->grid_height,
        'settings' => $placement->settings,
        'sort' => $placement->sort,
    ];
}

it('copies a dashboard for the actor: owned, not global or default, new uuids, version 1', function (): void {
    $source = cloneActionSource($this->ann, $this->bob, ['is_default' => true]);

    $copy = cloneActionRun($source, $this->bob);

    expect($copy->isNot($source))->toBeTrue()
        ->and($copy->uuid)->not->toBe($source->uuid)
        ->and($copy->name)->toBe('Ops (copy)')
        ->and($copy->isOwnedBy($this->bob))->toBeTrue()
        ->and($copy->is_global)->toBeFalse()
        ->and($copy->is_default)->toBeFalse()
        ->and($copy->version)->toBe(1);

    // The source is left as it was.
    expect($source->fresh()?->isOwnedBy($this->ann))->toBeTrue()
        ->and($source->fresh()?->is_default)->toBeTrue()
        ->and($source->fresh()?->version)->toBe(7);
});

it('copies every placement with its settings, uninstalled widgets included, under new uuids', function (): void {
    $source = cloneActionSource($this->ann, $this->bob);

    $copy = cloneActionRun($source, $this->ann);

    $original = $source->widgets()->get();
    $copied = $copy->widgets()->get();

    expect($copied)->toHaveCount(2)
        ->and($copied->map(cloneActionPlacement(...))->all())->toBe($original->map(cloneActionPlacement(...))->all())
        ->and(array_intersect($copied->pluck('uuid')->all(), $original->pluck('uuid')->all()))->toBe([])
        ->and($copied->firstWhere('widget_key', 'gone.widget')?->settings)->toBe(['kept' => ['as' => 'stored']])
        ->and(DashboardWidgetModel::query()->where('dashboard_id', $source->id)->count())->toBe(2);
});

it('does not copy the shares', function (): void {
    $source = cloneActionSource($this->ann, $this->bob);

    $copy = cloneActionRun($source, $this->ann);

    expect($copy->shares()->count())->toBe(0)
        ->and($source->shares()->count())->toBe(1);
});

it('names the copy as given', function (): void {
    $copy = cloneActionRun(cloneActionSource($this->ann, $this->bob), $this->ann, new CloneDashboardData(name: 'My ops'));

    expect($copy->name)->toBe('My ops');
});

it('truncates the default name to the name\'s max length, keeping the suffix', function (): void {
    $source = cloneActionSource($this->ann, $this->bob, ['name' => str_repeat('a', CloneDashboardData::NAME_MAX_LENGTH)]);

    $copy = cloneActionRun($source, $this->ann);

    expect(mb_strlen($copy->name))->toBe(CloneDashboardData::NAME_MAX_LENGTH)
        ->and($copy->name)->toEndWith(' (copy)')
        ->and(Str::startsWith($copy->name, 'aaaa'))->toBeTrue();
});

it('holds the clone name to the same max length in its rules', function (): void {
    expect(fn () => CloneDashboardData::from(['name' => str_repeat('a', CloneDashboardData::NAME_MAX_LENGTH + 1)]))
        ->toThrow(ValidationException::class);

    expect(CloneDashboardData::from(['name' => str_repeat('a', CloneDashboardData::NAME_MAX_LENGTH)])->name)
        ->toHaveLength(CloneDashboardData::NAME_MAX_LENGTH)
        ->and(CloneDashboardData::from([])->name)->toBeNull();
});

it('rolls the whole clone back when a placement fails to copy', function (): void {
    $source = cloneActionSource($this->ann, $this->bob);
    $dashboards = DashboardModel::query()->count();
    $placements = DashboardWidgetModel::query()->count();

    Event::fake([DashboardClonedActionEvent::class]);

    $copied = 0;

    Event::listen(DashboardWidgetCreatingEvent::class, function () use (&$copied): void {
        if (++$copied === 2) {
            throw new RuntimeException('The disk is full.');
        }
    });

    expect(fn () => cloneActionRun($source, $this->ann))->toThrow(RuntimeException::class, 'The disk is full.');

    expect(DashboardModel::query()->count())->toBe($dashboards)
        ->and(DashboardWidgetModel::query()->count())->toBe($placements);

    Event::assertNotDispatched(DashboardClonedActionEvent::class);
});

it('clones a global dashboard into an owned, non-global, non-default copy', function (): void {
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);
    $global->widgets()->create(['widget_key' => 'app.orders', 'grid_row' => 1, 'grid_column' => 1, 'grid_width' => 4, 'grid_height' => 2, 'settings' => [], 'sort' => 0]);

    $copy = cloneActionRun($global, $this->bob);

    expect($copy->is_global)->toBeFalse()
        ->and($copy->is_default)->toBeFalse()
        ->and($copy->isOwnedBy($this->bob))->toBeTrue()
        ->and($copy->name)->toBe('Company (copy)')
        ->and($copy->widgets()->count())->toBe(1)
        ->and($global->fresh()?->is_global)->toBeTrue();
});

it('refuses a copy with no actor to own it, keyed dashboard', function (): void {
    $source = cloneActionSource($this->ann, $this->bob);

    try {
        cloneActionRun($source, null);
        $this->fail('The clone was not refused.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['dashboard']);
    }

    expect(DashboardModel::query()->count())->toBe(1);
});

it('lets anyone who can see a dashboard clone it, and no one else', function (): void {
    $carl = User::forceCreate(['name' => 'Carl', 'email' => 'carl@example.com', 'password' => bcrypt('x')]);
    $source = cloneActionSource($this->ann, $this->bob);
    $global = DashboardModel::query()->create(['name' => 'Company', 'is_global' => true]);

    expect($this->ann->can('clone', $source))->toBeTrue()
        ->and($this->bob->can('clone', $source))->toBeTrue()
        ->and($carl->can('clone', $source))->toBeFalse()
        ->and($carl->can('clone', $global))->toBeTrue();
});

it('fires the cloning and cloned action events with the input and the copy', function (): void {
    Event::fake([DashboardCloningActionEvent::class, DashboardClonedActionEvent::class]);

    $source = cloneActionSource($this->ann, $this->bob);
    $copy = cloneActionRun($source, $this->bob, new CloneDashboardData(name: 'Mine'));

    Event::assertDispatched(
        DashboardCloningActionEvent::class,
        fn (DashboardCloningActionEvent $event): bool => $event->dashboard->is($source) && $event->data->name === 'Mine' && $event->actor?->is($this->bob) === true,
    );
    Event::assertDispatched(
        DashboardClonedActionEvent::class,
        fn (DashboardClonedActionEvent $event): bool => $event->dashboard->is($copy) && $event->source->is($source),
    );
});
