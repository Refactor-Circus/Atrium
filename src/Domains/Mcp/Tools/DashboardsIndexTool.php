<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardResource;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;

/**
 * `atrium.dashboards.index`: the dashboards the user may view (their own,
 * every global one and those shared with them), without their placements,
 * each with the user's `permission` on it.
 */
#[IsReadOnly]
#[Description('The dashboards the user may view: their own, every global one and those shared with them, each with the user\'s permission on it. Placements are left out; atrium-dashboards-show sends them.')]
final class DashboardsIndexTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.index';
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(DashboardResource::schema($schema)))->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $this->authorize('viewAny', DashboardModel::class);

        $http = $this->http();
        $manager = app(DashboardManager::class);

        return $this->structured($manager->collection($manager->visible($http), $http)->response($http));
    }
}
