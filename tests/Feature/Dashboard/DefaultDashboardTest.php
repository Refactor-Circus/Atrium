<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use Workbench\App\Models\User;

beforeEach(function (): void {
    $this->withEnvironment('local');

    $this->ann = User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => bcrypt('x')]);
});

/**
 * Seed dashboards from a table of rows, keyed by name: `owner` is ann, bob or
 * null (global), `shared` shares Bob's dashboard with Ann.
 *
 * @param  array<string, array{owner: 'ann'|'bob'|null, sort?: int, default?: bool, shared?: bool}>  $rows
 */
function defaultSeed(array $rows, User $ann, User $bob): void
{
    foreach ($rows as $name => $row) {
        $owner = match ($row['owner']) {
            'ann' => $ann,
            'bob' => $bob,
            default => null,
        };

        $dashboard = DashboardModel::query()->create([
            'name' => $name,
            'owner_type' => $owner?->getMorphClass(),
            'owner_id' => $owner?->getKey(),
            'is_global' => $owner === null,
            'is_default' => $row['default'] ?? false,
            'sort' => $row['sort'] ?? 0,
        ]);

        if ($row['shared'] ?? false) {
            DashboardShareModel::query()->create([
                'dashboard_id' => $dashboard->id,
                'audience_type' => 'user',
                'audience_id' => (string) $ann->getKey(),
                'permission' => SharePermission::View,
                'label' => 'Ann',
            ]);
        }
    }
}

it('picks the default dashboard tier by tier', function (array $rows, ?string $expected): void {
    defaultSeed($rows, $this->ann, $this->bob);

    $request = Request::create('/');
    $request->setUserResolver(fn (): User => $this->ann);

    expect(app(DashboardManager::class)->current($request)?->name)->toBe($expected);

    $response = $this->actingAs($this->ann)->getJson(route('atrium.dashboards.default'));

    if ($expected === null) {
        $response->assertNotFound();
    } else {
        $response->assertOk()->assertJsonPath('data.name', $expected);
    }
})->with([
    'the user\'s own default wins over a global one and a lower sort' => [[
        'Global' => ['owner' => null, 'sort' => 0],
        'Mine first' => ['owner' => 'ann', 'sort' => 0],
        'Mine default' => ['owner' => 'ann', 'sort' => 5, 'default' => true],
    ], 'Mine default'],
    'another user\'s default never counts' => [[
        'Bob default' => ['owner' => 'bob', 'default' => true, 'shared' => true, 'sort' => 0],
        'Global' => ['owner' => null, 'sort' => 9],
    ], 'Global'],
    'else the first global, by sort then name' => [[
        'Mine' => ['owner' => 'ann', 'sort' => 0],
        'Zeta' => ['owner' => null, 'sort' => 1],
        'Beta' => ['owner' => null, 'sort' => 2],
        'Alpha' => ['owner' => null, 'sort' => 1],
    ], 'Alpha'],
    'else the first visible, by sort, name then id' => [[
        'Mine b' => ['owner' => 'ann', 'sort' => 1],
        'Shared' => ['owner' => 'bob', 'sort' => 1, 'shared' => true],
        'Mine a' => ['owner' => 'ann', 'sort' => 1],
        'Hidden' => ['owner' => 'bob', 'sort' => 0],
    ], 'Mine a'],
    'nothing visible: null from the manager, 404 over HTTP' => [[
        'Hidden' => ['owner' => 'bob'],
    ], null],
]);

it('breaks a tie on sort and name by id', function (): void {
    defaultSeed(['Same' => ['owner' => 'ann', 'sort' => 0]], $this->ann, $this->bob);
    $first = DashboardModel::query()->sole();
    defaultSeed(['Same' => ['owner' => 'ann', 'sort' => 0]], $this->ann, $this->bob);

    $this->actingAs($this->ann)
        ->getJson(route('atrium.dashboards.default'))
        ->assertOk()
        ->assertJsonPath('data.uuid', $first->uuid);
});
