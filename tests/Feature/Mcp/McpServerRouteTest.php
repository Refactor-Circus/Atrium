<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Mcp;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\DomainServiceProvider;
use RefactorCircus\Atrium\Domains\Mcp\McpServiceProvider;
use RefactorCircus\Atrium\Tests\TestCase;
use ReflectionProperty;

/**
 * The MCP server (AC 9, D-020): `atrium.mcp` at `atrium.mcp.web.route`,
 * behind `atrium.mcp.web.middleware`, with laravel/mcp's Passport OAuth
 * routes, registered unless `atrium.mcp.web.enabled` is off; and the local
 * server `atrium`, registered only while `atrium.mcp.local.enabled` is on.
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

    protected function disableWebMcp(Application $app): void
    {
        $app['config']->set('atrium.mcp.web.enabled', false);
    }

    protected function disableWebMcpFromAnEnvString(Application $app): void
    {
        // An env string read without the coercion still turns it off.
        $app['config']->set('atrium.mcp.web.enabled', 'false');
    }

    protected function serveMcpOnAnotherRoute(Application $app): void
    {
        $app['config']->set('atrium.mcp.web.route', 'agents/atrium');
        $app['config']->set('atrium.mcp.web.middleware', ['auth:api']);
    }

    protected function serveMcpWithAnOlderConfig(Application $app): void
    {
        // A published config whose `mcp` section lacks `route` and `middleware`.
        $app['config']->set('atrium.mcp', ['web' => ['enabled' => true]]);
    }

    protected function enableLocalMcp(Application $app): void
    {
        $app['config']->set('atrium.mcp.local.enabled', true);
    }

    protected function enableLocalMcpUnderAnotherHandle(Application $app): void
    {
        $app['config']->set('atrium.mcp.local', ['enabled' => true, 'handle' => 'dashboards']);
    }

    public function test_the_mcp_domain_provider_is_registered(): void
    {
        $this->assertInstanceOf(McpServiceProvider::class, $this->app->getProvider(McpServiceProvider::class));
        $this->assertContains(McpServiceProvider::class, new ReflectionProperty(DomainServiceProvider::class, 'providers')->getDefaultValue());
    }

    public function test_the_web_server_and_the_oauth_routes_are_registered_by_default(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('mcp/atrium', $route->uri());
        $this->assertContains('POST', $route->methods());
        $this->assertSame(['api', 'auth:api', Authorize::class], array_values(array_intersect($route->gatherMiddleware(), ['api', 'auth:api', Authorize::class])));

        foreach (self::OAUTH_ROUTES as $name) {
            $this->assertTrue(Route::has($name), $name.' is missing with MCP on.');
        }
    }

    #[DefineEnvironment('disableWebMcp')]
    public function test_nothing_is_registered_with_the_web_server_off(): void
    {
        $this->assertFalse(Route::has('atrium.mcp'));

        foreach (self::OAUTH_ROUTES as $name) {
            $this->assertFalse(Route::has($name), $name.' is registered with MCP off.');
        }
    }

    #[DefineEnvironment('disableWebMcpFromAnEnvString')]
    public function test_a_false_string_turns_the_web_server_off(): void
    {
        $this->assertFalse(Route::has('atrium.mcp'));
        $this->assertFalse(Route::has('mcp.oauth.register'));
    }

    #[DefineEnvironment('serveMcpOnAnotherRoute')]
    public function test_the_route_and_middleware_come_from_config(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('agents/atrium', $route->uri());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertNotContains(Authorize::class, $route->gatherMiddleware());
    }

    #[DefineEnvironment('serveMcpWithAnOlderConfig')]
    public function test_an_absent_route_or_middleware_falls_back_to_the_default(): void
    {
        $route = Route::getRoutes()->getByName('atrium.mcp');

        $this->assertNotNull($route);
        $this->assertSame('mcp/atrium', $route->uri());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertContains(Authorize::class, $route->gatherMiddleware());
    }

    public function test_the_local_server_is_off_outside_local(): void
    {
        $this->assertFalse(config('atrium.mcp.local.enabled'));
        $this->assertNull(Mcp::getLocalServer('atrium'));
    }

    #[DefineEnvironment('enableLocalMcp')]
    public function test_the_local_server_is_registered_when_enabled(): void
    {
        $this->assertNotNull(Mcp::getLocalServer('atrium'));
    }

    #[DefineEnvironment('enableLocalMcpUnderAnotherHandle')]
    public function test_the_local_handle_comes_from_config(): void
    {
        $this->assertNotNull(Mcp::getLocalServer('dashboards'));
        $this->assertNull(Mcp::getLocalServer('atrium'));
    }

    public function test_a_guest_is_refused_by_the_guard(): void
    {
        $this->postJson(route('atrium.mcp'), ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertUnauthorized();
    }
}
