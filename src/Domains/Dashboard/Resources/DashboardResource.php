<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\DashboardPermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A dashboard, named by its uuid. Its placements are included when loaded,
 * as on a single dashboard; the list leaves them out.
 *
 * What the current user is to the dashboard (`owned`, `permission`) and the
 * placements' data are worked out before the resource is built and handed in
 * with `permission()`, `placementData()` and `deniedPlacements()` (see
 * DashboardManager), so the
 * resource never runs a resolver, a policy or reads the request. A resource
 * built without a permission says `view`, the least. What the user may do
 * to the dashboard goes in the response's `meta.abilities`, never in the
 * resource.
 *
 * @mixin DashboardModel
 */
final class DashboardResource extends JsonResource
{
    /**
     * Each placement's data, by uuid, for the placements that send it.
     *
     * @var array<string, array{data: array<array-key, mixed>|null, error?: array{message: string}}>
     */
    private array $placementData = [];

    /**
     * The placements of widgets the user may not use, by uuid.
     *
     * @var array<string, true>
     */
    private array $denied = [];

    private DashboardPermission $permission = DashboardPermission::View;

    /**
     * The placements, by uuid, whose widget the user may not use: they send
     * empty settings.
     *
     * @param  array<string, true>  $denied
     */
    public function deniedPlacements(array $denied): static
    {
        $this->denied = $denied;

        return $this;
    }

    /**
     * Send the given data with the placements it names by uuid. A placement
     * left out sends no `data` key.
     *
     * @param  array<string, array{data: array<array-key, mixed>|null, error?: array{message: string}}>  $data
     */
    public function placementData(array $data): static
    {
        $this->placementData = $data;

        return $this;
    }

    /**
     * What the current user is to the dashboard: its owner, an editor or a
     * viewer.
     */
    public function permission(DashboardPermission $permission): static
    {
        $this->permission = $permission;

        return $this;
    }

    /**
     * A dashboard as `toArray()` sends it. `widgets` is not required: the
     * dashboard list leaves the placements out.
     *
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string()->description('The dashboard\'s public identity: routes and inputs name it by this.')->required(),
            'name' => $schema->string()->required(),
            'is_default' => $schema->boolean()->required(),
            'is_global' => $schema->boolean()->description('Shown to every user, with no owner.')->required(),
            'owned' => $schema->boolean()->description('Whether the current user owns it.')->required(),
            'permission' => $schema->string()
                ->enum(array_column(DashboardPermission::cases(), 'value'))
                ->description('What the current user is to it: its owner, an editor (an edit share, or the manage-global ability on a global dashboard) or a viewer.')
                ->required(),
            'version' => $schema->integer()->description('Bumped by every change; sent back with a layout or update (409 when stale).')->required(),
            'widgets' => $schema->array()->items($schema->object(DashboardWidgetResource::schema($schema)))->description('Absent in the dashboard list.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'is_default' => $this->is_default,
            'is_global' => $this->is_global,
            'owned' => $this->permission === DashboardPermission::Owner,
            'permission' => $this->permission->value,
            'version' => $this->version,
            'widgets' => $this->whenLoaded('widgets', fn (): array => $this->widgets
                ->map(fn (DashboardWidgetModel $placement): array => new DashboardWidgetResource($placement)
                    ->data($this->placementData[$placement->uuid] ?? null)
                    ->denied(isset($this->denied[$placement->uuid]))
                    ->resolve($request))
                ->all()),
        ];
    }
}
