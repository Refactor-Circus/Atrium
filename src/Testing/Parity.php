<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Testing;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Domains\Mcp\Tools\AtriumTool;

/**
 * Whether every `atrium.*` API route has exactly one MCP tool, named after
 * the route with dots as dashes (`atrium.dashboards.layout` is
 * `atrium-dashboards-layout`), and every tool a route.
 *
 *     expect(Parity::check())->toBe(['missing' => [], 'stray' => []]);
 *
 * A route is Atrium's when its controller is under `RefactorCircus\Atrium\`
 * (`Parity::owns()`), so a route another package adds to Atrium's group,
 * such as Keen's history (`atrium.history.index`, with its own
 * `list-atrium-history-tool`), needs no Atrium tool. The page, its assets
 * and the MCP route itself are no API routes, and a plugin's routes
 * (`atrium.plugins.{key}.*`) are the plugin's own, so none of them needs one
 * either.
 */
final class Parity
{
    /**
     * The `atrium.*` routes that are not part of the JSON API.
     *
     * @var list<string>
     */
    public const array EXCLUDED = ['atrium.app', 'atrium.assets', 'atrium.mcp'];

    /**
     * The name prefix of the plugins' own routes, in Atrium's API group.
     */
    public const string PLUGIN_ROUTES = 'atrium.plugins.';

    /**
     * The namespace of the controllers whose routes are Atrium's own.
     */
    public const string NAMESPACE = 'RefactorCircus\\Atrium\\';

    /**
     * The API routes with no tool, by route name, and the tools with no
     * route or whose route already has one, by tool name; each list sorted.
     * Never throws: a gap is reported, not raised.
     *
     * @param  list<class-string<AtriumTool>|AtriumTool>|null  $tools  AtriumServer::TOOLS when null
     * @return array{missing: list<string>, stray: list<string>}
     */
    public static function check(?array $tools = null): array
    {
        $routes = self::apiRoutes();
        $expected = array_map(fn (string $route): string => str_replace('.', '-', $route), $routes);

        $covered = [];
        $stray = [];

        foreach ($tools ?? AtriumServer::TOOLS as $tool) {
            $name = (is_string($tool) ? app($tool) : $tool)->name();

            if (! in_array($name, $expected, true) || in_array($name, $covered, true)) {
                $stray[] = $name;

                continue;
            }

            $covered[] = $name;
        }

        $missing = array_values(array_filter(
            $routes,
            fn (string $route): bool => ! in_array(str_replace('.', '-', $route), $covered, true),
        ));

        sort($stray);

        return ['missing' => $missing, 'stray' => $stray];
    }

    /**
     * Whether Atrium serves the route: its controller is under
     * `RefactorCircus\Atrium\`. A closure, or a controller of another
     * package hooked into Atrium's group, is not Atrium's.
     */
    public static function owns(RoutingRoute $route): bool
    {
        $controller = $route->getControllerClass();

        return is_string($controller) && str_starts_with(ltrim($controller, '\\'), self::NAMESPACE);
    }

    /**
     * Every named `atrium.*` route of Atrium's own JSON API, sorted.
     *
     * @return list<string>
     */
    private static function apiRoutes(): array
    {
        $names = [];

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            $name = (string) $name;

            if (str_starts_with($name, 'atrium.')
                && ! str_starts_with($name, self::PLUGIN_ROUTES)
                && ! in_array($name, self::EXCLUDED, true)
                && self::owns($route)) {
                $names[] = $name;
            }
        }

        sort($names);

        return $names;
    }
}
