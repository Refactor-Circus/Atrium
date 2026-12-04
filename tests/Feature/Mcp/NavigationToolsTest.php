<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ShellTool;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;
use RefactorCircus\Atrium\Facades\Atrium;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The Navigation domain's tool (AC 11): the shell, sent as the route sends
 * it, as structured content without an outputSchema.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => bcrypt('secret')]);
});

it('sends the shell the route sends', function (): void {
    Atrium::nav(NavItem::make('Orders')->path('/orders'));

    $http = $this->actingAs($this->user)->getJson(route('atrium.shell'))->assertOk()->json();

    expect(McpCall::ok(ShellTool::class))->toBe($http)
        ->and($http['data']['user'])->not->toBeNull();
});

it('answers forbidden when the viewAtrium gate refuses, as the route answers 403', function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => false);

    $this->actingAs($this->user)->getJson(route('atrium.shell'))->assertForbidden();

    McpCall::fails(ShellTool::class, [], 'forbidden');
});
