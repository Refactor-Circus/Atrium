<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UnshareDashboardAction;

/**
 * `atrium.dashboards.shares.destroy`: removes one share, named by its uuid
 * among the dashboard's shares. The route answers 204 with no body, so the
 * tool answers with a line of text and no structured content.
 */
#[IsDestructive]
#[Description('Remove one share of a dashboard the user owns, by the share\'s uuid: its audience no longer sees the dashboard through it.')]
final class DashboardsSharesDestroyTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.shares.destroy';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'share' => $schema->string()->description('The share\'s uuid, from atrium-dashboards-shares-index.')->required(),
        ];
    }

    protected function respond(Request $request): Response
    {
        $share = $this->share($request, $this->dashboard($request));

        $this->authorize('delete', $share);

        app(UnshareDashboardAction::class)->execute($share);

        return Response::text('The share was removed.');
    }
}
