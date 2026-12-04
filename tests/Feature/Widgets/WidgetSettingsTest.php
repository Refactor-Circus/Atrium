<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\SaveDashboardLayoutAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\SaveDashboardLayoutData;
use RefactorCircus\Atrium\Domains\Dashboard\Data\WidgetPlacementData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardLayoutSavedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardWidgetResource;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Http\Resources\WidgetDefinitionResource;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;

/*
 * Widget settings (AC 24, 25; D-004, D-007, D-012): the definition API, and
 * the layout-save guard that checks every installed placement's settings.
 */

beforeEach(function (): void {
    app(WidgetRegistry::class)
        ->add(WidgetDefinition::make('app.orders')
            ->settings(['limit' => ['required', 'integer', 'min:1'], 'range' => 'nullable|in:week,month'])
            ->defaults(['range' => 'week'])
            ->resolve(fn (array $settings): array => ['settings' => $settings]))
        ->add(WidgetDefinition::make('app.notes'));

    $this->dashboard = DashboardModel::query()->create(['name' => 'Ops']);
});

/**
 * Save a layout through the action, catching the field-keyed failure.
 *
 * @param  array<int, WidgetPlacementData>  $widgets
 * @return array<string, array<int, string>>|null the errors, or null when it saved
 */
function settingsSaveErrors(DashboardModel $dashboard, array $widgets): ?array
{
    try {
        app(SaveDashboardLayoutAction::class)->execute($dashboard, new SaveDashboardLayoutData($widgets));
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422);

        return $exception->errors();
    }

    return null;
}

describe('the definition', function (): void {
    it('accepts any settings when it declares no rules, as in v2', function (): void {
        $definition = WidgetDefinition::make('app.free');

        $definition->validateSettings(['anything' => ['goes' => true]]);

        expect($definition->settings)->toBe([])
            ->and($definition->defaults)->toBe([])
            ->and($definition->settingsFor(['a' => 1]))->toBe(['a' => 1]);
    });

    it('holds the rules and defaults it was given', function (): void {
        $definition = WidgetDefinition::make('app.chart')
            ->settings(['limit' => 'required|integer'])
            ->defaults(['limit' => 10]);

        expect($definition->settings)->toBe(['limit' => 'required|integer'])
            ->and($definition->defaults)->toBe(['limit' => 10]);
    });

    it('merges stored settings over the defaults', function (): void {
        $definition = WidgetDefinition::make('app.chart')->defaults(['limit' => 10, 'range' => 'week']);

        expect($definition->settingsFor([]))->toBe(['limit' => 10, 'range' => 'week'])
            ->and($definition->settingsFor(['range' => 'month', 'colour' => 'red']))->toBe(['limit' => 10, 'range' => 'month', 'colour' => 'red']);
    });

    it('lists each setting with whether its rule requires it', function (): void {
        $definition = WidgetDefinition::make('app.chart')->settings([
            'limit' => ['required', 'integer'],
            'range' => 'required|string',
            'colour' => 'nullable|string',
            'title' => ['required_if:limit,5', 'string'],
        ]);

        expect(new WidgetDefinitionResource($definition)->resolve()['settings'])->toBe([
            ['key' => 'limit', 'required' => true],
            ['key' => 'range', 'required' => true],
            ['key' => 'colour', 'required' => false],
            ['key' => 'title', 'required' => false],
        ]);
    });

    it('validates the settings merged over the defaults, keyed under the attribute', function (): void {
        $definition = WidgetDefinition::make('app.chart')
            ->settings(['limit' => 'required|integer', 'range' => 'required|in:week,month'])
            ->defaults(['range' => 'week']);

        // The default fills `range`.
        $definition->validateSettings(['limit' => 5]);

        try {
            $definition->validateSettings(['range' => 'year'], 'widgets.3.settings');
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['widgets.3.settings.limit', 'widgets.3.settings.range']);

            return;
        }

        expect(false)->toBeTrue('Invalid settings were accepted.');
    });

    it('passes the merged settings to the resolver', function (): void {
        $definition = WidgetDefinition::make('app.chart')
            ->defaults(['range' => 'week', 'limit' => 10])
            ->resolve(fn (array $settings): array => $settings);

        expect($definition->resolveData(['limit' => 3]))->toBe(['range' => 'week', 'limit' => 3]);
    });
});

describe('the layout save', function (): void {
    it('validates every installed placement, with errors keyed by placement and setting', function (): void {
        $errors = settingsSaveErrors($this->dashboard, [
            new WidgetPlacementData('app.orders', settings: ['limit' => 5]),
            new WidgetPlacementData('app.notes', settings: ['whatever' => 1]),
            new WidgetPlacementData('app.orders', settings: ['limit' => 0, 'range' => 'year']),
            new WidgetPlacementData('app.orders'),
        ]);

        expect(array_keys($errors ?? []))->toBe([
            'widgets.2.settings.limit',
            'widgets.2.settings.range',
            'widgets.3.settings.limit',
        ]);
    });

    it('checks placements submitted unchanged, so an old placement failing new rules fails the save', function (): void {
        $old = $this->dashboard->widgets()->create(['widget_key' => 'app.orders', 'settings' => ['range' => 'week']]);
        $finished = [];
        Event::listen(DashboardLayoutSavedActionEvent::class, function (DashboardLayoutSavedActionEvent $event) use (&$finished): void {
            $finished[] = $event;
        });

        $errors = settingsSaveErrors($this->dashboard, [
            new WidgetPlacementData('app.notes'),
            new WidgetPlacementData('app.orders', settings: $old->settings, uuid: $old->uuid),
        ]);

        // Nothing was written: no new placement, the version did not move,
        // and no finished event fired.
        expect(array_keys($errors ?? []))->toBe(['widgets.1.settings.limit'])
            ->and($this->dashboard->widgets()->pluck('widget_key')->all())->toBe(['app.orders'])
            ->and($this->dashboard->fresh()?->version)->toBe(1)
            ->and($finished)->toBe([]);
    });

    it('checks an existing placement against the widget it was made for', function (): void {
        $old = $this->dashboard->widgets()->create(['widget_key' => 'app.orders', 'settings' => ['limit' => 2]]);

        // The payload names another widget, but the placement keeps its own.
        $errors = settingsSaveErrors($this->dashboard, [
            new WidgetPlacementData('app.notes', settings: [], uuid: $old->uuid),
        ]);

        expect(array_keys($errors ?? []))->toBe(['widgets.0.settings.limit']);
    });

    it('keys the errors by the placement\'s key in the layout', function (): void {
        $errors = settingsSaveErrors($this->dashboard, [
            0 => new WidgetPlacementData('app.notes'),
            2 => new WidgetPlacementData('app.orders'),
        ]);

        expect(array_keys($errors ?? []))->toBe(['widgets.2.settings.limit']);
    });

    it('leaves placements of uninstalled widgets unchecked, keeping their stored settings', function (): void {
        $orphan = $this->dashboard->widgets()->create(['widget_key' => 'uninstalled.widget', 'settings' => ['limit' => 'many']]);

        expect(settingsSaveErrors($this->dashboard, [
            new WidgetPlacementData('uninstalled.widget', settings: ['limit' => 'many'], uuid: $orphan->uuid),
            new WidgetPlacementData('gone.widget', settings: ['limit' => 'none']),
        ]))->toBeNull()
            ->and($orphan->fresh()?->settings)->toBe(['limit' => 'many']);
    });

    it('stores the settings exactly as submitted, without the defaults', function (): void {
        expect(settingsSaveErrors($this->dashboard, [new WidgetPlacementData('app.orders', settings: ['limit' => 5])]))->toBeNull();

        $placement = $this->dashboard->widgets()->sole();

        expect($placement->settings)->toBe(['limit' => 5])
            ->and(json_decode((string) $placement->getRawOriginal('settings'), true))->toBe(['limit' => 5]);
    });

    it('reaches existing placements with a later change to a default', function (): void {
        settingsSaveErrors($this->dashboard, [new WidgetPlacementData('app.orders', settings: ['limit' => 5])]);
        $placement = $this->dashboard->widgets()->sole();

        app(WidgetRegistry::class)->add(WidgetDefinition::make('app.orders')
            ->settings(['limit' => 'required|integer'])
            ->defaults(['range' => 'month', 'limit' => 1])
            ->resolve(fn (array $settings): array => ['settings' => $settings]));

        $payload = new DashboardWidgetResource($placement->fresh())->data(['data' => $placement->definition()?->resolveData($placement->settings ?? [])])->resolve();

        expect($payload['settings'])->toBe(['range' => 'month', 'limit' => 5])
            ->and($payload['data'])->toBe(['settings' => ['range' => 'month', 'limit' => 5]])
            ->and($placement->fresh()?->settings)->toBe(['limit' => 5]);
    });
});
