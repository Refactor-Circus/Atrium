<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UpdateDashboardShareAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardShareData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;

/**
 * `atrium.dashboards.shares.update`: changes one share, named by its uuid
 * among the dashboard's shares: its permission, its label, or both.
 */
#[IsIdempotent]
#[Description('Change one share of a dashboard the user owns, by the share\'s uuid: its permission, its label, or both.')]
final class DashboardsSharesUpdateTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.shares.update';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'share' => $schema->string()->description('The share\'s uuid, from atrium-dashboards-shares-index.')->required(),
            'permission' => $schema->string()->enum(array_column(SharePermission::cases(), 'value'))->description('What the audience may do: view the dashboard, or edit it too.'),
            'label' => $schema->string()->description('The label the share is shown with.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->object(DashboardShareResource::schema($schema))->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $share = $this->share($request, $this->dashboard($request));

        $this->authorize('update', $share);

        $validated = $this->validate($request, UpdateDashboardShareData::rules());

        $share = app(UpdateDashboardShareAction::class)->execute(
            $share,
            UpdateDashboardShareData::fromValidated($validated),
        );

        return $this->structured(DashboardShareResource::make($share)->response($this->http()));
    }
}
