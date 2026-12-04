<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\DeleteDashboardAction;

/**
 * `atrium.dashboards.destroy`: deletes a dashboard with its placements and
 * shares. The route answers 204 with no body, so the tool answers with a
 * line of text and no structured content.
 */
#[IsDestructive]
#[Description('Delete a dashboard, with its placements and shares. Only its owner may, or for a global dashboard a user with the manage-global ability.')]
final class DashboardsDestroyTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.destroy';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
        ];
    }

    protected function respond(Request $request): Response
    {
        $dashboard = $this->dashboard($request);

        $this->authorize('delete', $dashboard);

        app(DeleteDashboardAction::class)->execute($dashboard);

        return Response::text('The dashboard was deleted.');
    }
}
