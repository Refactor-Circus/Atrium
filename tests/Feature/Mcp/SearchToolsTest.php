<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SearchTool;
use RefactorCircus\Atrium\Domains\Search\Data\SearchResult;
use RefactorCircus\Atrium\Domains\Search\Data\SearchSource;
use RefactorCircus\Atrium\Domains\Search\Services\SearchRegistry;
use RefactorCircus\Atrium\Tests\Feature\Mcp\McpCall;
use Workbench\App\Models\User;

/*
 * The Search domain's tool (AC 11): global search, sent as the route sends
 * it, with the same query rules.
 */

beforeEach(function (): void {
    Gate::define('viewAtrium', fn ($user = null): bool => true);

    config()->set('atrium.search.concurrency', 'sync');
    config()->set('atrium.search.min_length', 2);

    app(SearchRegistry::class)->add(SearchSource::make('people')->using(fn (string $q): array => [
        SearchResult::make('Ada Lovelace', '/people/1')->subtitle('Analyst')->group('People'),
        SearchResult::make('Grace Hopper', '/people/2'),
    ]));

    $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => bcrypt('secret')]);
});

it('sends the results the route sends', function (): void {
    $http = $this->actingAs($this->user)->getJson(route('atrium.search', ['q' => 'ada']))->assertOk()->json();

    expect(McpCall::ok(SearchTool::class, ['q' => 'ada']))->toBe($http)
        ->and($http['data'])->toHaveCount(2);
});

it('trims the query before its length is checked, as the route does', function (): void {
    $this->actingAs($this->user);

    expect(McpCall::ok(SearchTool::class, ['q' => '  ada  ']))->toBe($this->getJson(route('atrium.search', ['q' => 'ada']))->json());
});

it('answers validation keyed by q for a query the route refuses with 422', function (mixed $q): void {
    $this->actingAs($this->user)->getJson(route('atrium.search', ['q' => $q]))->assertUnprocessable()->assertJsonValidationErrors(['q']);

    McpCall::fails(SearchTool::class, ['q' => $q], 'validation', ['q']);
})->with([
    'too short' => ['a'],
    'too short once trimmed' => ['  a  '],
    'too long' => [str_repeat('x', 256)],
]);
