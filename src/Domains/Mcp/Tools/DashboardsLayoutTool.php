<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\SaveDashboardLayoutAction;
use RefactorCircus\Atrium\Domains\Dashboard\Data\SaveDashboardLayoutData;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;

/**
 * `atrium.dashboards.layout`: saves a dashboard's full layout and answers
 * with the dashboard as it now stands.
 *
 * Placements are named by `uuid`, one of this dashboard's; one without a
 * uuid is new, and one left out is deleted. Placements of widgets the user
 * may not place are dropped, and the dashboard's placements of those widgets
 * are left as they are; the others keep their indexes, so a settings
 * error names the placement sent (`widgets.{i}.settings.{key}`). The
 * `version` sent must be the dashboard's, or the save is a conflict.
 */
#[IsIdempotent]
#[Description('Save a dashboard\'s full layout, in order: each placement names its widget_key, keeps its uuid when it already exists, and may set its grid cell and settings. Placements left out are removed. Send the version you loaded: a dashboard changed since is a conflict. Settings are checked against the widget\'s rules (see atrium-widgets-index).')]
final class DashboardsLayoutTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.dashboards.layout';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dashboard' => $this->dashboardArgument($schema),
            'version' => $schema->integer()->description('The dashboard version the layout was made from.')->required(),
            'widgets' => $schema->array()->items($schema->object([
                'uuid' => $schema->string()->description('The placement\'s uuid; left out for a new placement.'),
                'widget_key' => $schema->string()->description('The widget\'s key, from atrium-widgets-index.')->required(),
                'grid_row' => $schema->integer(),
                'grid_column' => $schema->integer(),
                'grid_width' => $schema->integer(),
                'grid_height' => $schema->integer(),
                'settings' => $schema->object()->description('The placement\'s settings, stored as sent; the widget\'s defaults are merged on read.'),
            ]))->description('Every placement the dashboard keeps, in order.')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function outputSchema(JsonSchema $schema): array
    {
        return $this->dashboardSchema($schema);
    }

    /**
     * Saving replaces every placement: it needs `update` on the dashboard,
     * `delete` on each placement it may remove, and `create` on placements
     * when it adds any.
     */
    protected function respond(Request $request): ResponseFactory
    {
        $dashboard = $this->dashboard($request);
        $submitted = $request->get('widgets');

        $this->authorize('update', $dashboard);

        foreach ($dashboard->widgets()->get() as $placement) {
            $this->authorize('delete', $placement);
        }

        if (is_array($submitted) && $submitted !== []) {
            $this->authorize('create', DashboardWidgetModel::class, [$dashboard]);
        }

        $validated = $this->validate($request, SaveDashboardLayoutData::rules($dashboard));

        $http = $this->http();
        $available = app(WidgetRegistry::class)->available($http);

        // The action leaves the dashboard's placements of widgets this user
        // may not use as they are, as the route does.
        $dashboard = app(SaveDashboardLayoutAction::class)->execute(
            $dashboard,
            SaveDashboardLayoutData::fromValidated([...$validated, 'widgets' => $this->placements($validated, $available)]),
            fn (string $key): bool => isset($available[$key]),
        );

        return $this->structured(app(DashboardManager::class)->resource($dashboard, $http)->response($http));
    }

    /**
     * The placements of widgets this user may place, each at its index in
     * the payload.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, WidgetDefinition>  $available
     * @return array<int, array<string, mixed>>
     */
    private function placements(array $validated, array $available): array
    {
        /** @var array<int, array<string, mixed>> $submitted */
        $submitted = $validated['widgets'] ?? [];

        return array_filter(
            $submitted,
            fn (array $widget): bool => is_string($widget['widget_key'] ?? null) && isset($available[$widget['widget_key']]),
        );
    }
}
