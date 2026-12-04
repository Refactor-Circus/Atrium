<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ScreensShowTool;
use RefactorCircus\Atrium\Domains\Screens\Data\TabDefinition;
use RefactorCircus\Atrium\Facades\Atrium;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use RefactorCircus\Atrium\Tests\Fixtures\Integrations\IntegrationFixture;
use Workbench\App\Models\User;

/*
 * The Integrations domain's tool (AC 11): a screen a suite integration
 * declares, sent as `atrium.screens.show` sends it. The fixture integration
 * declares `cortex.records` (list) and `cortex.record` (detail).
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    IntegrationFixture::registerFakes('cortex');

    Atrium::screens()
        ->tab('cortex.record', TabDefinition::make('acme.first')->label('First')->public()->resolve(fn (): array => ['from' => 'first']))
        ->tab('cortex.record', TabDefinition::make('acme.second')->label('Second')->public()->resolve(fn (): array => ['from' => 'second']));

    $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => bcrypt('secret')]);
});

it('sends the screen the route sends', function (array $arguments): void {
    $http = $this->actingAs($this->user)->getJson(route('atrium.screens.show', $arguments))->assertOk()->json();

    expect(McpCall::ok(ScreensShowTool::class, $arguments))->toBe($http);
})->with([
    'a list screen' => [['screen' => 'cortex.records']],
    'a detail screen with its record' => [['screen' => 'cortex.record', 'record' => '42']],
    'a detail screen on another tab' => [['screen' => 'cortex.record', 'record' => '42', 'tab' => 'acme.second']],
]);

it('opens the tab asked for and resolves only its data', function (): void {
    $this->actingAs($this->user);

    $screen = McpCall::ok(ScreensShowTool::class, ['screen' => 'cortex.record', 'tab' => 'acme.second'])['data'];

    expect($screen['open_tab'])->toBe('acme.second')
        ->and($screen['record'])->toBeNull();
});

it('answers not_found for a screen no active integration declares, as the route answers 404', function (string $screen): void {
    $this->actingAs($this->user)->getJson(route('atrium.screens.show', $screen))->assertNotFound();

    McpCall::fails(ScreensShowTool::class, ['screen' => $screen], 'not_found');
})->with(['cortex.nothing', 'roster.records', 'atrium.settings']);
