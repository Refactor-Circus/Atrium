<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Mcp;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\DomainServiceProvider;
use RefactorCircus\Atrium\Domains\Mcp\McpServiceProvider;
use RefactorCircus\Atrium\Tests\TestCase;
use ReflectionProperty;

/**
 * The MCP server's web route (AC 9): `atrium.mcp` at `atrium.mcp.path`,
 * behind `atrium.mcp.middleware`, with laravel/mcp's Passport OAuth routes,
 * registered only when `atrium.mcp.enabled` is exactly `true`.
 */
class McpServerRouteTest extends TestCase
{
    /**
     * The routes `Mcp::oauthRoutes()` always adds (the bare `.well-known`
     * ones are skipped when the host has its own).
     */
    private const array OAUTH_ROUTES = [
        'mcp.oauth.protected-resource.nested',
        'mcp.oauth.authorization-server.nested',
        'mcp.oauth.register',
    ];

    protected function enableMcp(Application $app): void
    {
        $app['config']->set('atrium.mcp.enabled', true);
    }

    protected function enableMcpOnAnotherPath(Application $app): void
    {
        $app['config']->set('atrium.mcp.enabled', true);
        $app['config']->set('atrium.mcp.path', 'agents/atrium');
        $app['config']->set('atrium.mcp.middleware', ['auth:api']);
    }

    protected function enableMcpWithAnOlderConfig(Application $app): void
    {
        // A published config from before `path` and `middleware` existed.
        $app['config']->set('atrium.mcp', ['enabled' => true]);
    }

    protected function enableMcpLoosely(Application $app): void
    {
        // A truthy value that is not `true` (a published config without
        // the coercion) fails closed.
        $app['config']->set('atrium.mcp.enabled', '1');
    }

    public function test_the_mcp_domain_provider_is_registered(): void
    {
        $this->assertInstanceOf(McpServiceProvider::class, $this->app->getProvider(McpServiceProvider::class));
        $this->assertContains(McpServiceProvider::class, new ReflectionProperty(DomainServiceProvider::class, 'providers')->getDefaultValue());
    }

    public function test_nothing_is_registered_by_default(): void
    {
        $this->assertFalse(config('atrium.mcp.enabled'));
        $this->assertFalse(Route::has('atrium.mcp'));

        foreach (self::OAUTH_ROUTES as $name) {
            $this->assertFalse(Route::has($name), $name.' is registered with MCP off.');
        }
    }

    #[DefineEnvironment('enableMcpLoosely')]
    public function test_nothing_is_registered_unless_enabled_is_exactly_true(): void
    {
        $this->assertFalse(Route::has('atrium.mcp'));
        $this->assertFalse(Route::has('mcp.oauth.register'));
    }

    #[DefineEnvironment('enableMcp')]
    public function test_the_server_and_the_oauth_routes_are_registered_when_enabled(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('mcp/atrium', $route->uri());
        $this->assertContains('POST', $route->methods());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertContains(Authorize::class, $route->gatherMiddleware());

        foreach (self::OAUTH_ROUTES as $name) {
            $this->assertTrue(Route::has($name), $name.' is missing with MCP on.');
        }
    }

    #[DefineEnvironment('enableMcpOnAnotherPath')]
    public function test_the_path_and_middleware_come_from_config(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('agents/atrium', $route->uri());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertNotContains(Authorize::class, $route->gatherMiddleware());
    }

    #[DefineEnvironment('enableMcpWithAnOlderConfig')]
    public function test_an_absent_path_or_middleware_falls_back_to_the_default(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('mcp/atrium', $route->uri());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertContains(Authorize::class, $route->gatherMiddleware());
    }

    #[DefineEnvironment('enableMcp')]
    public function test_a_guest_is_refused_by_the_guard(): void
    {
        $this->postJson(route('atrium.mcp'), ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertUnauthorized();
    }
}
