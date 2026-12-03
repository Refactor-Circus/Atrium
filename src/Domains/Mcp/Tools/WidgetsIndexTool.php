<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Widgets\Http\Resources\WidgetDefinitionResource;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;

/**
 * `atrium.widgets.index`: the widgets the user may place, with each one's
 * setting defaults (an object, `{}` when none) and setting keys. Whoever may
 * list dashboards may see what can go on them.
 */
#[IsReadOnly]
#[Description('The widget catalogue: the widgets the user may place on a dashboard, with their sizes, setting defaults and setting keys.')]
final class WidgetsIndexTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.widgets.index';
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(WidgetDefinitionResource::schema($schema)))->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $this->authorize('viewAny', DashboardModel::class);

        $http = $this->http();

        return $this->structured(WidgetDefinitionResource::collection(array_values(app(WidgetRegistry::class)->available($http)))->response($http));
    }
}
