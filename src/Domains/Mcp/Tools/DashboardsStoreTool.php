<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\CreateDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CreateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;

/**
 * `atrium.dashboards.store`: creates a dashboard owned by the user, or a
 * global one (`is_global`), which needs the manage-global ability as well.
 */
#[Description('Create a dashboard owned by the user, or a global one shown to everyone (is_global, which needs the manage-global ability). Answers with the new dashboard.')]
final class DashboardsStoreTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.store';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The dashboard\'s name.')->required(),
            'is_global' => $schema->boolean()->description('Shown to every user, with no owner; needs the manage-global ability.'),
        ];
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
        $this->authorize('create', DashboardModel::class);

        if ($request->boolean('is_global')) {
            $this->authorize('manageGlobal', DashboardModel::class);
        }

        $validated = $this->validate($request, CreateDashboardData::rules());

        $http = $this->http();
        $manager = app(DashboardManager::class);

        $dashboard = app(CreateDashboardAction::class)->execute(
            CreateDashboardData::fromValidated($validated),
            $this->actor(),
        );

        return $this->structured($manager->resource($dashboard, $http)->response($http));
    }
}
