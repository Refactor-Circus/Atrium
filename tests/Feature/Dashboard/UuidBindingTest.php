<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
});

it('gives every dashboard a uuid on create, keeping the integer id as its key', function (): void {
    $first = DashboardModel::query()->create(['name' => 'Ops']);
    $second = DashboardModel::query()->create(['name' => 'Ops']);

    expect(Str::isUuid($first->uuid))->toBeTrue()
        ->and($first->uuid)->not->toBe($second->uuid)
        ->and($first->getKeyName())->toBe('id')
        ->and($first->getKey())->toBeInt()
        ->and($first->fresh()?->uuid)->toBe($first->uuid);
});

it('binds every dashboard route by uuid', function (string $name): void {
    $route = Route::getRoutes()->getByName($name);

    expect($route?->bindingFieldFor('dashboard'))->toBe('uuid');
})->with([
    'atrium.dashboards.show',
    'atrium.dashboards.update',
    'atrium.dashboards.destroy',
    'atrium.dashboards.layout',
    'atrium.dashboards.widgets.show',
]);

it('addresses a dashboard by its uuid, so two dashboards with one name stay apart', function (): void {
    $older = DashboardModel::query()->create(['name' => 'Ops', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
    $newer = DashboardModel::query()->create(['name' => 'Ops', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);
    $newer->widgets()->create(['widget_key' => 'app.orders']);

    expect(route('atrium.dashboards.show', $newer))->toEndWith('/dashboards/'.$newer->uuid);

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $newer->uuid))
        ->assertOk()
        ->assertJsonPath('data.uuid', $newer->uuid)
        ->assertJsonCount(1, 'data.widgets');

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $older->uuid))
        ->assertOk()
        ->assertJsonCount(0, 'data.widgets');
});

it('answers 404 for a uuid that names no dashboard, or a slug', function (string $key): void {
    DashboardModel::query()->create(['name' => 'Ops', 'owner_type' => $this->ann->getMorphClass(), 'owner_id' => $this->ann->getKey()]);

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.show', $key))
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
})->with([
    'an unknown uuid' => ['0199a3c1-0000-7000-8000-000000000000'],
    'a v2 slug' => ['ops'],
]);
