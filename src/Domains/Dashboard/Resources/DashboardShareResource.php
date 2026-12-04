<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * One share of a dashboard, named by its uuid: the audience it reaches (its
 * alias from `atrium.audiences.types` and its key), the label whoever shared
 * it typed (never read from the audience, D-003), and what it lets the
 * audience do.
 *
 * @mixin DashboardShareModel
 */
final class DashboardShareResource extends JsonResource
{
    /**
     * A share as `toArray()` sends it.
     *
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string()->description('The share\'s public identity: the update and destroy routes name it by this.')->required(),
            'audience_type' => $schema->string()->description('The audience alias, one of atrium.audiences.types.')->required(),
            'audience_id' => $schema->string()->description('The audience model\'s key, as a string.')->required(),
            'label' => $schema->string()->description('The label typed when sharing; never derived from the audience.')->required(),
            'permission' => $schema->string()
                ->enum(array_column(SharePermission::cases(), 'value'))
                ->description('What the share lets its audience do: view the dashboard, or edit it too.')
                ->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'audience_type' => $this->audience_type,
            'audience_id' => $this->audience_id,
            'label' => $this->label,
            'permission' => $this->permission->value,
        ];
    }
}
