<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\CloneDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\CloneDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;

/**
 * `atrium.dashboards.clone`: copies a dashboard the user can see into a new
 * one of their own, with every placement and its settings but none of its
 * shares. A dashboard they cannot see is not found.
 */
#[Description('Copy a dashboard the user can see into a new dashboard of their own, with every placement and its settings but not its shares. The name defaults to "{name} (copy)". Answers with the copy.')]
final class DashboardsCloneTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.clone';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'name' => $schema->string()->description('The copy\'s name; "{name} (copy)" when left out.'),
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

        $this->authorize('clone', $dashboard);

        $validated = $this->validate($request, CloneDashboardData::rules());

        $http = $this->http();
        $manager = app(DashboardManager::class);

        $copy = app(CloneDashboardAction::class)->execute(
            $dashboard,
            CloneDashboardData::fromValidated($validated),
            $this->actor(),
        );

        return $this->structured($manager->resource($copy, $http)->response($http));
    }
}
