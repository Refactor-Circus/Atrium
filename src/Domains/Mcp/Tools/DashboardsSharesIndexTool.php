<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardShareResource;

/**
 * `atrium.dashboards.shares.index`: a dashboard's shares, oldest first. Only
 * its owner may list them.
 */
#[IsReadOnly]
#[Description('The shares of a dashboard the user owns, oldest first: each audience it is shared with, its label and whether it may view or edit.')]
final class DashboardsSharesIndexTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.shares.index';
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

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(DashboardShareResource::schema($schema)))->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $dashboard = $this->dashboard($request);

        $this->authorize('viewAny', DashboardShareModel::class, [$dashboard]);

        return $this->structured(DashboardShareResource::collection($dashboard->shares()->orderBy('id')->get())->response($this->http()));
    }
}
