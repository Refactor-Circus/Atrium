<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Mcp;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Domains\Mcp\Tools\AtriumTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsCloneTool;
use RefactorCircus\Atrium\Domains\Navigation\Http\Controllers\ShellController;
use RefactorCircus\Atrium\Testing\Parity;
use RefactorCircus\Atrium\Tests\TestCase;

/**
 * Every `atrium.*` API route has exactly one tool, named after the route
 * with dots as dashes (AC 10), checked with the MCP server on, so its own
 * `atrium.mcp` route is there to be excluded. A route is Atrium's when its
 * controller is under `RefactorCircus\Atrium\` (D-004): Keen's history route
 * and any other package's route in Atrium's group need no Atrium tool.
 */
class ParityTest extends TestCase
{
    /**
     * The JSON API's routes, v2's fourteen plus clone and the four share
     * routes.
     */
    private const array API_ROUTES = [
        'atrium.shell',
        'atrium.settings.index',
        'atrium.settings.show',
        'atrium.search',
        'atrium.screens.show',
        'atrium.widgets.index',
        'atrium.dashboards.default',
        'atrium.dashboards.index',
        'atrium.dashboards.store',
        'atrium.dashboards.show',
        'atrium.dashboards.update',
        'atrium.dashboards.destroy',
        'atrium.dashboards.layout',
        'atrium.dashboards.widgets.show',
        'atrium.dashboards.clone',
        'atrium.dashboards.shares.index',
        'atrium.dashboards.shares.store',
        'atrium.dashboards.shares.update',
        'atrium.dashboards.shares.destroy',
    ];

    public function test_every_api_route_has_exactly_one_tool_and_no_tool_is_stray(): void
    {
        $this->assertTrue(Route::has('atrium.mcp'));

        $this->assertSame(['missing' => [], 'stray' => []], Parity::check());
    }

    public function test_the_server_has_one_tool_per_api_route_named_after_it(): void
    {
        $names = array_map(fn (string $tool): string => app($tool)->name(), AtriumServer::TOOLS);

        $expected = array_map(fn (string $route): string => str_replace('.', '-', $route), self::API_ROUTES);

        sort($names);
        sort($expected);

        $this->assertSame($expected, $names);
    }

    public function test_the_page_the_assets_and_the_mcp_route_are_excluded_by_a_constant_list(): void
    {
        $this->assertSame(['atrium.app', 'atrium.assets', 'atrium.mcp'], Parity::EXCLUDED);
    }

    public function test_it_reports_a_route_without_a_tool_and_a_tool_without_a_route(): void
    {
        $stray = new class extends AtriumTool
        {
            public function route(): string
            {
                return 'atrium.nowhere';
            }

            protected function respond(Request $request): Response|ResponseFactory
            {
                return Response::text('Never called.');
            }
        };

        $tools = [...array_values(array_diff(AtriumServer::TOOLS, [DashboardsCloneTool::class])), $stray];

        $this->assertSame(
            ['missing' => ['atrium.dashboards.clone'], 'stray' => ['atrium-nowhere']],
            Parity::check($tools),
        );
    }

    public function test_it_reports_a_new_api_route_with_no_tool(): void
    {
        Route::get('atrium/api/reports', [ShellController::class, 'show'])->name('atrium.reports.index');
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame(['missing' => ['atrium.reports.index'], 'stray' => []], Parity::check());
    }

    public function test_a_route_is_atriums_when_its_controller_is_under_atriums_namespace(): void
    {
        $this->assertTrue(Parity::owns($this->route('atrium.shell')));
        $this->assertTrue(Parity::owns($this->route('atrium.dashboards.shares.destroy')));
    }

    public function test_keens_history_route_in_atriums_group_is_not_atriums_api_and_needs_no_tool(): void
    {
        $history = $this->route('atrium.history.index');

        $this->assertSame('atrium/api/history', $history->uri());
        $this->assertFalse(Parity::owns($history));
        $this->assertNotContains('atrium.history.index', Parity::EXCLUDED);

        $this->assertSame(['missing' => [], 'stray' => []], Parity::check());
    }

    public function test_another_packages_route_in_atriums_group_needs_no_tool(): void
    {
        Route::redirect('atrium/api/elsewhere', '/')->name('atrium.elsewhere.index');
        Route::get('atrium/api/closure', fn (): string => 'closure')->name('atrium.closure.index');
        Route::getRoutes()->refreshNameLookups();

        $this->assertFalse(Parity::owns($this->route('atrium.elsewhere.index')));
        $this->assertFalse(Parity::owns($this->route('atrium.closure.index')));

        $this->assertSame(['missing' => [], 'stray' => []], Parity::check());
    }

    private function route(string $name): RoutingRoute
    {
        $route = Route::getRoutes()->getByName($name);

        $this->assertInstanceOf(RoutingRoute::class, $route, $name);

        return $route;
    }

    public function test_a_second_tool_for_the_same_route_is_stray(): void
    {
        $this->assertSame(
            ['missing' => [], 'stray' => ['atrium-dashboards-clone']],
            Parity::check([...AtriumServer::TOOLS, DashboardsCloneTool::class]),
        );
    }

    public function test_it_lists_every_route_as_missing_for_no_tools_in_name_order(): void
    {
        $routes = self::API_ROUTES;
        sort($routes);

        $this->assertSame(['missing' => $routes, 'stray' => []], Parity::check([]));
    }

    public function test_plugin_routes_are_the_plugins_own_and_need_no_atrium_tool(): void
    {
        Route::get('atrium/api/plugins/acme/orders', fn (): string => 'orders')->name('atrium.plugins.acme.orders');
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame(['missing' => [], 'stray' => []], Parity::check());
    }
}
