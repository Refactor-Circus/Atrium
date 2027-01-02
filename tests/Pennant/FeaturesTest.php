<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Laravel\Pennant\Feature;
use RefactorCircus\Keystone\Features\Features;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('atrium.api', 'atrium.mcp', 'atrium.history.api', 'atrium.history.mcp', 'atrium.client', 'atrium.search-classification');
});

it('answers 404 on the front end while its flag is off', function (): void {
    Gate::define('viewAtrium', fn (): bool => true);
    $this->actingAs(pennantUser());

    $this->get('/atrium')->assertOk();

    Feature::for(null)->deactivate('atrium.client');
    Feature::deactivateForEveryone('atrium.client');

    $this->get('/atrium')->assertNotFound();
});

it('closes the OAuth routes together with the MCP server', function (): void {
    $check = app(Features::class)->middleware('atrium.mcp')[0];
    $routes = array_filter(
        app('router')->getRoutes()->getRoutes(),
        fn (Route $route): bool => $route->getName() === 'atrium.mcp' || str_contains($route->uri(), 'oauth-') || $route->uri() === 'oauth/register',
    );

    expect(count($routes))->toBeGreaterThan(2);

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain($check);
    }

    Feature::for(null)->deactivate('atrium.mcp');

    $this->postJson('/oauth/register', ['redirect_uris' => ['https://client.test']])->assertNotFound();
});

function pennantUser(): User
{
    return (new User)->forceFill(['id' => 1, 'name' => 'Ada', 'email' => 'ada@example.com']);
}
