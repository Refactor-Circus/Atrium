<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;

/**
 * `atrium.dashboards.update`: renames a dashboard, makes it the default, or
 * turns it global or back. Changing `is_global` either way needs the
 * manage-global ability. The `version` sent must be the dashboard's, or the
 * change is a conflict.
 */
#[IsIdempotent]
#[Description('Rename a dashboard, make it the user\'s default, or turn it global or back (which needs the manage-global ability). Send the version you loaded: a dashboard changed since is a conflict.')]
final class DashboardsUpdateTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.update';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'name' => $schema->string()->description('A new name.'),
            'is_default' => $schema->boolean()->description('Whether it is the dashboard the user opens first.'),
            'is_global' => $schema->boolean()->description('Shown to every user, with no owner; changing it needs the manage-global ability.'),
            'version' => $schema->integer()->description('The dashboard version the change was made from.')->required(),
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
        $dashboard = $this->dashboard($request);

        $this->authorize('update', $dashboard);

        // Sending the value it already has changes nothing, so needs nothing more.
        if ($request->has('is_global') && $request->boolean('is_global') !== $dashboard->is_global) {
            $this->authorize('manageGlobal', DashboardModel::class);
        }

        $validated = $this->validate($request, UpdateDashboardData::rules());

        $http = $this->http();
        $manager = app(DashboardManager::class);

        $dashboard = app(UpdateDashboardAction::class)->execute(
            $dashboard,
            UpdateDashboardData::fromValidated($validated),
            $this->actor(),
        );

        return $this->structured($manager->resource($dashboard, $http)->response($http));
    }
}
