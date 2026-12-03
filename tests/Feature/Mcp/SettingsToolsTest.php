<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsShowTool;
use RefactorCircus\Atrium\Domains\Screens\Data\SectionDefinition;
use RefactorCircus\Atrium\Domains\Settings\Data\SettingsPanel;
use RefactorCircus\Atrium\Domains\Settings\Services\SettingsRegistry;
use RefactorCircus\Atrium\Facades\Atrium;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The Settings domain's tools (AC 11): the panel list and one panel, each
 * with its screen, sent as the routes send them.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    app(SettingsRegistry::class)
        ->add(SettingsPanel::make('shop')->label('Shop')->sort(2)->resolve(fn (): array => ['currency' => 'USD']))
        ->add(SettingsPanel::make('mail')->label('Mail')->sort(1))
        ->add(SettingsPanel::make('secret')->label('Secret')->authorize(fn (): bool => false));

    Atrium::screens()->section('atrium.settings-panel', 'before', SectionDefinition::make('acme.before')->public()->resolve(fn (): array => ['from' => 'acme']));

    $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => bcrypt('secret')]);
});

it('sends the panel list the route sends', function (): void {
    $http = $this->actingAs($this->user)->getJson(route('atrium.settings.index'))->assertOk()->json();

    expect(McpCall::ok(SettingsIndexTool::class))->toBe($http)
        ->and(array_column($http['data'], 'key'))->toBe(['mail', 'shop']);
});

it('sends one panel with its data and screen', function (): void {
    $http = $this->actingAs($this->user)->getJson(route('atrium.settings.show', 'shop'))->assertOk()->json();

    expect(McpCall::ok(SettingsShowTool::class, ['panel' => 'shop']))->toBe($http)
        ->and($http['screen']['sections']['before'])->not->toBeEmpty();
});

it('answers not_found for an unknown panel or one the user may not see, as the route answers 404', function (string $panel): void {
    $this->actingAs($this->user)->getJson(route('atrium.settings.show', $panel))->assertNotFound();

    McpCall::fails(SettingsShowTool::class, ['panel' => $panel], 'not_found');
})->with(['nope', 'secret']);

it('answers validation keyed by panel when none is named', function (): void {
    $this->actingAs($this->user);

    McpCall::fails(SettingsShowTool::class, [], 'validation', ['panel']);
});
