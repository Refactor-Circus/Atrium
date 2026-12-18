<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Atrium\Domains\Mcp\Tools\AtriumTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsCloneTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDefaultTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsLayoutTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesUpdateTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsUpdateTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsWidgetsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ScreensShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SearchTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ShellTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\WidgetsIndexTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * Atrium's MCP server: one tool per `atrium.*` API route (Parity checks it),
 * each doing what its route does, as the signed-in user, and Keen's
 * `list-atrium-history-tool` while `atrium.keen.history.mcp` is on.
 */
#[Name('Atrium')]
#[Version('2.1.0')]
#[Instructions(
    'Atrium is this application\'s dashboard and admin shell. Every tool acts as the signed-in user and is named after '.
    'the API route it mirrors (atrium-dashboards-show for atrium.dashboards.show). Dashboards are named by uuid: '.
    'atrium-dashboards-index lists the ones the user may view (their own, every global one and those shared with them) '.
    'and atrium-dashboards-default gives the one to open first. A dashboard holds placements of widgets; '.
    'atrium-widgets-index is the catalogue of widgets the user may place, with each one\'s setting keys and defaults. '.
    'Changes to a dashboard (atrium-dashboards-update, atrium-dashboards-layout) send the version last loaded and fail '.
    'with a conflict when it changed since: reload and retry. A layout save replaces every placement. Only a dashboard\'s '.
    'owner may delete, share or unshare it; shares give an audience view or edit, under a label you choose. '.
    'Errors carry a code: forbidden, not_found, validation (with errors keyed by field) or conflict.',
)]
final class AtriumServer extends Server
{
    /**
     * Every tool the server offers, behind ToolSearch: one per `atrium.*`
     * API route.
     *
     * @var list<class-string<AtriumTool>>
     */
    public const array TOOLS = [
        // Navigation, settings, search and screens
        ShellTool::class,
        SettingsIndexTool::class,
        SettingsShowTool::class,
        SearchTool::class,
        ScreensShowTool::class,

        // Widgets
        WidgetsIndexTool::class,

        // Dashboards
        DashboardsDefaultTool::class,
        DashboardsIndexTool::class,
        DashboardsStoreTool::class,
        DashboardsShowTool::class,
        DashboardsUpdateTool::class,
        DashboardsDestroyTool::class,
        DashboardsLayoutTool::class,
        DashboardsWidgetsShowTool::class,
        DashboardsCloneTool::class,

        // Shares
        DashboardsSharesIndexTool::class,
        DashboardsSharesStoreTool::class,
        DashboardsSharesUpdateTool::class,
        DashboardsSharesDestroyTool::class,
    ];

    /**
     * The tools behind ToolSearch; `createContext()` adds Keen's history tool.
     *
     * @var array<class-string<ToolSearch>, list<class-string<AtriumTool>|Tool>>
     */
    protected array $tools = [
        ToolSearch::class => self::TOOLS,
    ];

    /**
     * Every tool, with Keen's history tool decided again for each context
     * (Keen 4): assigned from `TOOLS`, so building the context twice adds it
     * once.
     */
    public function createContext(): ServerContext
    {
        $this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('atrium')]];

        return parent::createContext();
    }
}
