<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Api;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\EnsureFeaturesAreEnabled;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\ForceJsonResponse;
use RefactorCircus\Atrium\Testing\Parity;
use RefactorCircus\Atrium\Tests\Fixtures\FeaturedPlugin;
use RefactorCircus\Atrium\Tests\Fixtures\RoutedPlugin;
use RefactorCircus\Atrium\Tests\TestCase;
use SplFileInfo;

/**
 * Atrium's API surface (AC 1, 2, 3 and 12): the exact routes, their group and
 * where they are loaded from.
 */
final class RoutesApiTest extends TestCase
{
    /**
     * Every Atrium route: name => [method, uri, binding fields].
     *
     * @var array<string, array{0: string, 1: string, 2: array<string, string>}>
     */
    private const array ROUTES = [
        'atrium.shell' => ['GET', 'atrium/api/shell', []],
        'atrium.dashboards.default' => ['GET', 'atrium/api/dashboard', []],
        'atrium.dashboards.index' => ['GET', 'atrium/api/dashboards', []],
        'atrium.dashboards.show' => ['GET', 'atrium/api/dashboards/{dashboard}', ['dashboard' => 'uuid']],
        'atrium.dashboards.store' => ['POST', 'atrium/api/dashboards', []],
        'atrium.dashboards.update' => ['PUT', 'atrium/api/dashboards/{dashboard}', ['dashboard' => 'uuid']],
        'atrium.dashboards.destroy' => ['DELETE', 'atrium/api/dashboards/{dashboard}', ['dashboard' => 'uuid']],
        'atrium.dashboards.layout' => ['PUT', 'atrium/api/dashboards/{dashboard}/layout', ['dashboard' => 'uuid']],
        'atrium.dashboards.widgets.show' => ['GET', 'atrium/api/dashboards/{dashboard}/widgets/{widget}', ['dashboard' => 'uuid', 'widget' => 'uuid']],
        'atrium.dashboards.clone' => ['POST', 'atrium/api/dashboards/{dashboard}/clone', ['dashboard' => 'uuid']],
        'atrium.dashboards.shares.index' => ['GET', 'atrium/api/dashboards/{dashboard}/shares', ['dashboard' => 'uuid']],
        'atrium.dashboards.shares.store' => ['POST', 'atrium/api/dashboards/{dashboard}/shares', ['dashboard' => 'uuid']],
        'atrium.dashboards.shares.update' => ['PATCH', 'atrium/api/dashboards/{dashboard}/shares/{share}', ['dashboard' => 'uuid', 'share' => 'uuid']],
        'atrium.dashboards.shares.destroy' => ['DELETE', 'atrium/api/dashboards/{dashboard}/shares/{share}', ['dashboard' => 'uuid', 'share' => 'uuid']],
        'atrium.widgets.index' => ['GET', 'atrium/api/widgets', []],
        'atrium.search' => ['GET', 'atrium/api/search', []],
        'atrium.settings.index' => ['GET', 'atrium/api/settings', []],
        'atrium.settings.show' => ['GET', 'atrium/api/settings/{panel}', []],
        // The screens suite integrations declare (AC 44).
        'atrium.screens.show' => ['GET', 'atrium/api/screens/{screen}', []],
        // Plugin routes (AC 12), from the two fixture plugins configured below.
        'atrium.plugins.routed.index' => ['GET', 'atrium/api/plugins/routed', []],
        'atrium.plugins.featured.index' => ['GET', 'atrium/api/plugins/featured', []],
    ];

    /**
     * The group's middleware: JSON rendering forced first, then the
     * configured `atrium.routes.middleware` (default `['api', 'auth:api',
     * Authorize]`, D-015).
     *
     * @var list<string>
     */
    private const array GROUP = [ForceJsonResponse::class, 'api', 'auth:api', Authorize::class];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app->make(Repository::class)->set('atrium.plugins', [RoutedPlugin::class, FeaturedPlugin::class]);
    }

    protected function disableRoutes($app): void
    {
        $app->make(Repository::class)->set('atrium.routes.enabled', false);
    }

    /**
     * Atrium's API routes and the plugins', by name.
     *
     * @return array<string, RoutingRoute>
     */
    private function atriumRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (is_string($name) && $this->isAtriums($route)) {
                $routes[$name] = $route;
            }
        }

        return $routes;
    }

    /**
     * Whether the route is in Atrium's API (D-004): Atrium's own, by its
     * controller, or a plugin's. The page, its assets and the MCP server
     * (`Parity::EXCLUDED`, McpServerRouteTest covers the last) are no API,
     * and a route another package hooks into the group, such as Keen's
     * history (`atrium.history.index`), is that package's.
     */
    private function isAtriums(RoutingRoute $route): bool
    {
        $name = (string) $route->getName();

        return ! in_array($name, Parity::EXCLUDED, true)
            && (Parity::owns($route) || str_starts_with($name, Parity::PLUGIN_ROUTES));
    }

    public function test_atrium_registers_exactly_its_api_routes(): void
    {
        $names = array_keys($this->atriumRoutes());
        sort($names);

        $expected = array_keys(self::ROUTES);
        sort($expected);

        $this->assertSame($expected, $names);
    }

    public function test_each_route_has_its_method_uri_and_public_binding(): void
    {
        $routes = $this->atriumRoutes();

        foreach (self::ROUTES as $name => [$method, $uri, $bindings]) {
            $route = $routes[$name];

            $this->assertSame($method, $route->methods()[0], $name);
            $this->assertSame($uri, $route->uri(), $name);

            foreach ($route->parameterNames() as $parameter) {
                $this->assertSame($bindings[$parameter] ?? null, $route->bindingFieldFor($parameter), $name.' {'.$parameter.'}');
            }
        }

        $this->assertTrue($routes['atrium.dashboards.widgets.show']->enforcesScopedBindings());
        $this->assertTrue($routes['atrium.dashboards.shares.update']->enforcesScopedBindings());
        $this->assertTrue($routes['atrium.dashboards.shares.destroy']->enforcesScopedBindings());
    }

    public function test_no_other_route_is_served_under_the_prefix(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'atrium') && $this->isAtriums($route)) {
                $this->assertArrayHasKey((string) $route->getName(), self::ROUTES, $route->uri());
            }
        }
    }

    public function test_keens_history_route_sits_in_the_group_but_is_not_atriums(): void
    {
        $history = Route::getRoutes()->getByName('atrium.history.index');

        $this->assertInstanceOf(RoutingRoute::class, $history);
        $this->assertSame('atrium/api/history', $history->uri());
        $this->assertFalse(Parity::owns($history));
        $this->assertArrayNotHasKey('atrium.history.index', $this->atriumRoutes());
    }

    public function test_every_atrium_route_carries_the_group_middleware_with_authorize_last(): void
    {
        $this->assertSame(['api', 'auth:api', Authorize::class], config('atrium.routes.middleware'));

        foreach ($this->atriumRoutes() as $name => $route) {
            $middleware = $route->gatherMiddleware();

            $this->assertSame(self::GROUP, array_slice($middleware, 0, count(self::GROUP)), $name);

            // Only a plugin's own feature gate follows the group, and only on
            // its routes; every other route ends with Authorize.
            $expected = $name === 'atrium.plugins.featured.index'
                ? [...self::GROUP, EnsureFeaturesAreEnabled::class.':beta']
                : self::GROUP;

            $this->assertSame($expected, $middleware, $name);
        }
    }

    public function test_authorize_runs_before_route_model_binding(): void
    {
        // Building the HTTP kernel syncs the `api` group and the middleware
        // priority to the router, as serving a request does.
        $this->app->make(HttpKernel::class);

        $router = $this->app->make(Router::class);

        foreach ($this->atriumRoutes() as $name => $route) {
            $stack = array_values($router->gatherRouteMiddleware($route));

            $this->assertSame(ForceJsonResponse::class, $stack[0], $name);
            $this->assertContains(Authorize::class, $stack, $name);
            $this->assertContains(SubstituteBindings::class, $stack, $name);
            $this->assertLessThan(
                array_search(SubstituteBindings::class, $stack, true),
                array_search(Authorize::class, $stack, true),
                $name,
            );
        }
    }

    #[DefineEnvironment('disableRoutes')]
    public function test_disabled_routes_register_nothing(): void
    {
        $this->assertSame([], $this->atriumRoutes());

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array($route->getName(), Parity::EXCLUDED, true)) {
                $this->assertStringStartsNotWith('atrium', $route->uri());
            }
        }
    }

    public function test_no_domain_has_an_api_routes_file(): void
    {
        $this->assertSame([], glob($this->src().'/Domains/*/api.php') ?: []);
    }

    public function test_nothing_loads_routes_through_the_dashboard_group(): void
    {
        foreach ($this->phpFiles($this->src()) as $file) {
            $this->assertStringNotContainsString('loadDashboardRoutesFrom', (string) file_get_contents($file), $file);
            $this->assertStringNotContainsString('dashboardRouteAttributes', (string) file_get_contents($file), $file);
        }
    }

    public function test_each_domain_loads_its_own_routes_file_through_keystone(): void
    {
        $files = glob($this->src().'/Domains/*/routes.php') ?: [];

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $domain = basename(dirname($file));
            $provider = (string) file_get_contents(dirname($file).'/'.$domain.'ServiceProvider.php');

            $this->assertStringContainsString("loadApiRoutesFrom(__DIR__.'/routes.php')", $provider, $domain);
        }
    }

    private function src(): string
    {
        return dirname(__DIR__, 3).'/src';
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
