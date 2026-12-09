<?php

declare(strict_types=1);

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardResource;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
});

it('sends is_global, owned and permission for the current user, by uuid and without a slug', function (): void {
    $mine = DashboardModel::query()->create(['name' => 'Mine', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey(), 'sort' => 0]);
    $viewed = DashboardModel::query()->create(['name' => 'Viewed', 'owner_type' => $this->bob->getMorphClass(), 'owner_id' => $this->bob->getKey(), 'sort' => 1]);
    $edited = DashboardModel::query()->create(['name' => 'Edited', 'owner_type' => $this->bob->getMorphClass(), 'owner_id' => $this->bob->getKey(), 'sort' => 2]);
    $global = DashboardModel::query()->create(['name' => 'Global', 'is_global' => true, 'sort' => 3]);

    foreach ([[$viewed, SharePermission::View], [$edited, SharePermission::Edit]] as [$dashboard, $permission]) {
        DashboardShareModel::query()->create([
            'dashboard_id' => $dashboard->id,
            'audience_type' => 'user',
            'audience_id' => (string) $this->ann->getKey(),
            'permission' => $permission,
            'label' => 'Ann',
        ]);
    }

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.index'))
        ->assertOk()
        ->assertExactJson([
            'data' => [
                ['uuid' => $mine->uuid, 'name' => 'Mine', 'is_default' => false, 'is_global' => false, 'owned' => true, 'permission' => 'owner', 'version' => 1],
                ['uuid' => $viewed->uuid, 'name' => 'Viewed', 'is_default' => false, 'is_global' => false, 'owned' => false, 'permission' => 'view', 'version' => 1],
                ['uuid' => $edited->uuid, 'name' => 'Edited', 'is_default' => false, 'is_global' => false, 'owned' => false, 'permission' => 'edit', 'version' => 1],
                ['uuid' => $global->uuid, 'name' => 'Global', 'is_default' => false, 'is_global' => true, 'owned' => false, 'permission' => 'view', 'version' => 1],
            ],
        ]);

    $this->actingAs($this->bob)
        ->getJson(route('atrium.dashboards.show', $edited))
        ->assertOk()
        ->assertJsonPath('data.owned', true)
        ->assertJsonPath('data.permission', 'owner')
        ->assertJsonMissingPath('data.slug')
        ->assertJsonMissingPath('data.is_shared');
});

it('declares the new fields in its schema', function (): void {
    $schema = DashboardResource::schema(new JsonSchemaTypeFactory);
    $permission = $schema['permission']->toArray();

    expect(array_keys($schema))->toBe(['uuid', 'name', 'is_default', 'is_global', 'owned', 'permission', 'version', 'widgets'])
        ->and($schema['uuid']->toArray()['type'])->toBe('string')
        ->and($schema['is_global']->toArray()['type'])->toBe('boolean')
        ->and($schema['owned']->toArray()['type'])->toBe('boolean')
        ->and($permission['type'])->toBe('string')
        ->and($permission['enum'])->toBe(['owner', 'edit', 'view']);
});
