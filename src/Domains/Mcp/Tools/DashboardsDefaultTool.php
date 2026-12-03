<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;

/**
 * `atrium.dashboards.default`: the dashboard to open, as the show tool sends
 * it: the user's own default, else the first global one, else the first they
 * may view. Not found when they may view none; reading never creates one.
 */
#[IsReadOnly]
#[IsIdempotent]
#[Description('The dashboard to open when none is named: the user\'s own default, else the first global one, else the first they may view, with its placements, their data and what the user may do to it.')]
final class DashboardsDefaultTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.default';
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return $this->dashboardSchema($schema);
    }

    protected function respond(Request $request): ResponseFactory
    {
        $this->authorize('viewAny', DashboardModel::class);

        $http = $this->http();
        $manager = app(DashboardManager::class);

        $dashboard = $manager->current($http)
            ?? throw (new ModelNotFoundException)->setModel(DashboardModel::class);

        return $this->structured($manager->resource($dashboard, $http)->response($http));
    }
}
