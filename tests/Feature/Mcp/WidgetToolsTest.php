<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Mcp\Tools\WidgetsIndexTool;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The Widgets domain's tool (AC 11, 24): the catalogue the user may place
 * from, sent as `atrium.widgets.index` sends it, `defaults` as an object.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    app(WidgetRegistry::class)
        ->add(WidgetDefinition::make('app.orders')->label('Orders'))
        ->add(WidgetDefinition::make('app.feed')->label('Feed')->settings(['limit' => ['required', 'integer']])->defaults(['limit' => 5]))
        ->add(WidgetDefinition::make('app.private')->authorize(fn (): bool => false));

    $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => bcrypt('secret')]);
});

it('sends the catalogue the route sends', function (): void {
    $http = $this->actingAs($this->user)->getJson(route('atrium.widgets.index'))->assertOk();

    expect(McpCall::ok(WidgetsIndexTool::class))->toBe($http->json())
        ->and(array_column($http->json('data'), 'key'))->toBe(['app.orders', 'app.feed']);
});

it('sends empty defaults as a JSON object, as the route does', function (): void {
    $this->actingAs($this->user);

    $text = implode("\n", McpCall::tool(WidgetsIndexTool::class)['text']);

    expect($text)->toContain('"defaults":{}')
        ->and($text)->not->toContain('"defaults":[]');
});

it('answers forbidden when the viewAtrium gate refuses, as the route answers 403', function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => false);

    $this->actingAs($this->user)->getJson(route('atrium.widgets.index'))->assertForbidden();

    McpCall::fails(WidgetsIndexTool::class, [], 'forbidden');
});
