<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Support\ServiceProvider;

class McpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerMcpServer();
    }

    /**
     * Serve AtriumServer at `atrium.mcp.path` as the route `atrium.mcp`,
     * behind `atrium.mcp.middleware`, with laravel/mcp's Passport OAuth
     * routes for clients to sign in through (D-008). Only when
     * `atrium.mcp.enabled` is exactly `true` and the path is set: anything
     * else, a truthy string included, registers neither. A published config
     * older than `path` or `middleware` gets their defaults, so the route is
     * never served without its guard.
     */
    private function registerMcpServer(): void
    {
        $config = $this->app->make(Repository::class);

        $path = $config->get('atrium.mcp.path', 'mcp/atrium');
        $middleware = $config->get('atrium.mcp.middleware', ['auth:api', Authorize::class]);

        if ($config->get('atrium.mcp.enabled') !== true || ! is_string($path) || $path === '' || $this->routesAreCached()) {
            return;
        }

        Mcp::oauthRoutes();

        Mcp::web($path, AtriumServer::class)
            ->middleware(is_array($middleware) ? array_values(array_filter($middleware, is_string(...))) : [])
            ->name('atrium.mcp');

        // The name is given after the route joined the collection.
        Route::getRoutes()->refreshNameLookups();
    }
}
