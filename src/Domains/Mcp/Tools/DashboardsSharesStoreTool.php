<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\ShareDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\ShareDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;

/**
 * `atrium.dashboards.shares.store`: shares a dashboard the user owns with an
 * audience. Sharing again with the same audience replaces its permission and
 * label, with no second share (D-014).
 */
#[Description('Share a dashboard the user owns with an audience (an alias from atrium.audiences.types and the key of one of its models), with a label you choose and a permission, view or edit. Sharing again with the same audience replaces its permission and label.')]
final class DashboardsSharesStoreTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.shares.store';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'audience_type' => $schema->string()->description('The audience alias, one of atrium.audiences.types, such as user.')->required(),
            'audience_id' => $schema->string()->description('The audience model\'s key.')->required(),
            'permission' => $schema->string()->enum(array_column(SharePermission::cases(), 'value'))->description('What the audience may do: view the dashboard, or edit it too.')->required(),
            'label' => $schema->string()->description('The label the share is shown with; never read from the audience.')->required(),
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
        $dashboard = $this->dashboard($request);

        $this->authorize('create', DashboardShareModel::class, [$dashboard]);

        $validated = $this->validate($request, ShareDashboardData::rules());

        $share = app(ShareDashboardAction::class)->execute(
            $dashboard,
            ShareDashboardData::fromValidated($validated),
        );

        return $this->structured(DashboardShareResource::make($share)->response($this->http()));
    }
}
