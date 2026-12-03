<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardWidgetResource;
use RefactorCircus\Atrium\Domains\Dashboard\Services\PlacementResolver;

/**
 * `atrium.dashboards.widgets.show`: one placement with its data, for widgets
 * defined `->lazy()`. The placement is found among the dashboard's, so one
 * on another dashboard is not found; an orphaned placement, or one whose
 * widget the user may not see, is not found either.
 */
#[IsReadOnly]
#[Description('One placement of a dashboard by uuid, with its resolved data: how a lazy widget\'s data is loaded.')]
final class DashboardsWidgetsShowTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.widgets.show';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'widget' => $schema->string()->description('The placement\'s uuid.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->object(DashboardWidgetResource::schema($schema))->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $widget = $this->placement($request, $this->dashboard($request));

        $this->authorize('view', $widget);

        $definition = $widget->definition();
        $http = $this->http();

        abort_if($definition === null || ! $definition->isAuthorized($http), 404);

        return $this->structured(new DashboardWidgetResource($widget)->data(app(PlacementResolver::class)->one($widget))->response($http));
    }

    /**
     * The placement the `widget` argument names by uuid, among the
     * dashboard's placements.
     *
     * @throws ModelNotFoundException<DashboardWidgetModel>
     */
    private function placement(Request $request, DashboardModel $dashboard): DashboardWidgetModel
    {
        /** @var string $uuid */
        $uuid = $this->validate($request, ['widget' => ['required', 'string']])['widget'];

        $widget = Str::isUuid($uuid) ? $dashboard->widgets()->where('uuid', $uuid)->first() : null;

        if (! $widget instanceof DashboardWidgetModel) {
            throw (new ModelNotFoundException)->setModel(DashboardWidgetModel::class, [$uuid]);
        }

        return $widget;
    }
}
