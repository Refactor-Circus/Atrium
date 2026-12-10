<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Testing;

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
 * The page, its assets and the MCP route itself are no API routes, a
 * plugin's routes (`atrium.plugins.{key}.*`) are the plugin's own, and the
 * history route (`atrium.history.index`) is Keen's, which brings its own
 * tool (`list-atrium-history-tool`), so none of them needs a tool.
 */
final class Parity
{
    /**
     * The `atrium.*` routes that are not Atrium's own JSON API.
     *
     * @var list<string>
     */
    public const array EXCLUDED = ['atrium.app', 'atrium.assets', 'atrium.mcp', 'atrium.history.index'];

    /**
     * The name prefix of the plugins' own routes, in Atrium's API group.
     */
    public const string PLUGIN_ROUTES = 'atrium.plugins.';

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
     * Every named `atrium.*` route of the JSON API, sorted.
     *
     * @return list<string>
     */
    private static function apiRoutes(): array
    {
        $names = array_values(array_filter(
            array_keys(Route::getRoutes()->getRoutesByName()),
            fn (string $name): bool => str_starts_with($name, 'atrium.')
                && ! str_starts_with($name, self::PLUGIN_ROUTES)
                && ! in_array($name, self::EXCLUDED, true),
        ));

        sort($names);

        return $names;
    }
}
