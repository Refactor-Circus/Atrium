<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Support\ServiceProvider;
use RefactorCircus\Keystone\Features\Features;

/**
 * Atrium's MCP server, read from the suite's shared `mcp` config shape
 * (`mcp.web`, `mcp.local`) with Keystone's switches, as Keystone's
 * `registerMcpServer()` reads it. Atrium registers the server itself because
 * its web route also brings laravel/mcp's OAuth routes and is named
 * `atrium.mcp`, which Keystone's helper does neither of.
 */
class McpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerLocalServer();
        $this->registerWebServer();
    }

    /**
     * Serve AtriumServer at `atrium.mcp.web.route` as the route `atrium.mcp`,
     * behind `atrium.mcp.web.middleware`, with laravel/mcp's Passport OAuth
     * routes for clients to sign in through (D-008). On unless
     * `atrium.mcp.web.enabled` is off (D-020); a route left empty registers
     * neither. A published config without `route` or `middleware` gets their
     * defaults, so the route is never served without its guard.
     */
    private function registerWebServer(): void
    {
        $config = $this->app->make(Repository::class);

        $route = $config->get('atrium.mcp.web.route', 'mcp/atrium');
        $middleware = $config->get('atrium.mcp.web.middleware', ['api', 'auth:api', Authorize::class]);

        $features = $this->app->make(Features::class);

        if (! $features->registers('atrium.mcp') || ! is_string($route) || $route === '' || $this->routesAreCached()) {
            return;
        }

        // They include an open client registration, so they close with the
        // server. No one is signed in there: everyone's value decides.
        Route::middleware($features->middleware('atrium.mcp'))->group(function (): void {
            Mcp::oauthRoutes();
        });

        Mcp::web($route, AtriumServer::class)
            ->middleware($features->guard(is_array($middleware) ? array_filter($middleware, is_string(...)) : [], ['atrium.mcp']))
            ->name('atrium.mcp');

        // The name is given after the route joined the collection.
        Route::getRoutes()->refreshNameLookups();
    }

    /**
     * Serve AtriumServer over stdio as `php artisan mcp:start {handle}`
     * (`atrium.mcp.local.handle`, default `atrium`), only while
     * `atrium.mcp.local.enabled` is on: the shipped config turns it on only
     * when APP_ENV is `local`.
     */
    private function registerLocalServer(): void
    {
        if (! $this->package()->flag('mcp.local.enabled', false)) {
            return;
        }

        $handle = $this->app->make(Repository::class)->get('atrium.mcp.local.handle');

        Mcp::local(is_string($handle) && $handle !== '' ? $handle : 'atrium', AtriumServer::class);
    }
}
