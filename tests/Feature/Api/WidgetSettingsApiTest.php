<?php

declare(strict_types=1);

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardWidgetResource;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Http\Resources\WidgetDefinitionResource;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use Workbench\App\Models\User;

/*
 * Widget settings over HTTP (AC 24, 25; D-012): the catalogue's `defaults`
 * and `settings`, the 422 a layout save answers, and the merged settings a
 * placement sends.
 */

beforeEach(function (): void {
    $this->withEnvironment('local');

    app(WidgetRegistry::class)
        ->add(WidgetDefinition::make('app.orders')
            ->label('Orders')
            ->settings(['limit' => ['required', 'integer', 'min:1'], 'range' => 'nullable|in:week,month'])
            ->defaults(['range' => 'week'])
            ->resolve(fn (array $settings): array => ['settings' => $settings]))
        ->add(WidgetDefinition::make('app.notes')->label('Notes'))
        ->add(WidgetDefinition::make('app.private')->authorize(fn (): bool => false));

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);

    $this->dashboard = DashboardModel::query()->create([
        'name' => 'Mine',
        'owner_type' => $this->ann->getMorphClass(),
        'owner_id' => $this->ann->getKey(),
    ]);
});

it('sends each widget\'s defaults as an object and its settings as a list of keys', function (): void {
    $response = $this->actingAs($this->ann)
        ->getJson(route('atrium.widgets.index'))
        ->assertOk()
        ->assertJsonPath('data.0.key', 'app.orders')
        ->assertJsonPath('data.0.defaults', ['range' => 'week'])
        ->assertJsonPath('data.0.settings', [
            ['key' => 'limit', 'required' => true],
            ['key' => 'range', 'required' => false],
        ])
        ->assertJsonPath('data.1.key', 'app.notes')
        ->assertJsonPath('data.1.settings', []);

    // A widget without defaults sends `{}`, never `[]`.
    expect((string) $response->getContent())->toContain('"defaults":{}')
        ->not->toContain('"defaults":[]');
});

it('declares defaults and settings in the catalogue schema', function (): void {
    $schema = new JsonSchemaTypeFactory;
    $object = $schema->object(WidgetDefinitionResource::schema($schema))->toArray();

    expect($object['required'])->toContain('defaults', 'settings')
        ->and($object['properties']['defaults']['type'])->toBe('object')
        ->and($object['properties']['settings']['type'])->toBe('array')
        ->and($object['properties']['settings']['items']['required'])->toBe(['key', 'required']);
});

it('answers a layout with invalid settings with a 422 keyed by the submitted placement', function (): void {
    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.layout', $this->dashboard), [
            'version' => 1,
            'widgets' => [
                // Dropped: the user may not place it. The index still counts.
                ['widget_key' => 'app.private'],
                ['widget_key' => 'app.notes', 'settings' => ['anything' => true]],
                ['widget_key' => 'app.orders', 'settings' => ['limit' => 0]],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['widgets.2.settings.limit'])
        ->assertJsonMissingValidationErrors(['widgets.1.settings.limit', 'widgets.1.settings.anything']);

    expect($this->dashboard->widgets()->count())->toBe(0)
        ->and($this->dashboard->fresh()?->version)->toBe(1);
});

it('saves the settings as submitted and sends them merged over the defaults', function (): void {
    $this->actingAs($this->ann)
        ->putJson(route('atrium.dashboards.layout', $this->dashboard), [
            'version' => 1,
            'widgets' => [['widget_key' => 'app.orders', 'settings' => ['limit' => 5]]],
        ])
        ->assertOk()
        ->assertJsonPath('data.widgets.0.settings', ['range' => 'week', 'limit' => 5])
        ->assertJsonPath('data.widgets.0.data', ['settings' => ['range' => 'week', 'limit' => 5]]);

    expect($this->dashboard->widgets()->sole()->settings)->toBe(['limit' => 5]);
});

it('describes a placement\'s settings as merged over the widget\'s defaults', function (): void {
    $schema = new JsonSchemaTypeFactory;
    $object = $schema->object(DashboardWidgetResource::schema($schema))->toArray();

    expect($object['properties']['settings']['description'])->toContain('defaults');
});
