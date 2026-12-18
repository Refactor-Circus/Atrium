<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Atrium\Domains\Integrations\Data\ScreenDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Data\SearchSourceDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationRegistry;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;
use RefactorCircus\Atrium\Domains\Navigation\Services\NavigationRegistry;
use RefactorCircus\Atrium\Domains\Search\Services\SearchRegistry;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use RefactorCircus\Atrium\Tests\Fixtures\Integrations\IntegrationFixture;

/*
 * The Almanac integration: Almanac's manifest (its own
 * `atrium/src/integration.json`, copied to the fixture manifests) declares
 * four nav items in a "Knowledge" group, three widgets, one search source
 * and five screens. Almanac ships its API on (`almanac.routes.enabled`),
 * under `api/almanac`.
 */

beforeEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

afterEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

/**
 * Almanac's shipped `routes` config: its API on, under `api/almanac`.
 *
 * @return array{enabled: bool, prefix: string, middleware: list<string>}
 */
function almanacShippedRoutes(): array
{
    return ['enabled' => true, 'prefix' => 'api/almanac', 'middleware' => ['api', 'auth:api']];
}

/**
 * Almanac installed with its shipped routes, then registered.
 */
function registerAlmanac(): IntegrationRegistry
{
    IntegrationFixture::installed('almanac');
    config()->set('almanac.routes', almanacShippedRoutes());

    return IntegrationFixture::register();
}

describe('gating', function (): void {
    it('registers with Almanac\'s shipped routes, at /api/almanac, gated by almanac.atrium', function (): void {
        Log::spy();

        $integration = registerAlmanac()->get('almanac');

        expect($integration)->not->toBeNull()
            ->and($integration?->label)->toBe('Almanac')
            ->and($integration?->apiBase)->toBe('/api/almanac')
            ->and($integration?->features)->toBe(['almanac.atrium']);

        Log::shouldNotHaveReceived('warning');
    });

    it('does not register while almanac.routes.enabled is false, and warns once', function (): void {
        Log::spy();

        IntegrationFixture::installed('almanac');
        config()->set('almanac.routes', [...almanacShippedRoutes(), 'enabled' => false]);

        expect(IntegrationFixture::register()->all())->toBe([]);

        app()->forgetInstance(IntegrationRegistry::class);

        expect(IntegrationFixture::register()->all())->toBe([]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'almanac.routes.enabled')
            && str_contains($message, 'atrium.integrations.almanac.api_base'))->once();
    });

    it('registers nothing while Almanac is not installed', function (): void {
        IntegrationFixture::installed();
        config()->set('almanac.routes', almanacShippedRoutes());

        expect(IntegrationFixture::register()->all())->toBe([]);
    });

    it('registers nothing while the integration is disabled', function (mixed $enabled): void {
        config()->set('atrium.integrations.almanac.enabled', $enabled);

        expect(registerAlmanac()->all())->toBe([]);
    })->with([
        'false' => [false],
        'the string "false"' => ['false'],
    ]);

    it('takes atrium.integrations.almanac.api_base over its route prefix', function (): void {
        config()->set('atrium.integrations.almanac.api_base', 'https://almanac.example.com/api');

        expect(registerAlmanac()->get('almanac')?->apiBase)->toBe('https://almanac.example.com/api');
    });
});

describe('declarations', function (): void {
    it('declares four nav items in a Knowledge group', function (): void {
        $navigation = registerAlmanac()->get('almanac')?->navigation ?? [];

        expect(array_map(fn (NavItem $item): array => [$item->label, $item->icon, $item->resolveUrl(), $item->group, $item->sort], $navigation))->toBe([
            ['Library', 'i-lucide-library', '/almanac/library', 'Knowledge', 50],
            ['Search playground', 'i-lucide-text-search', '/almanac/search', 'Knowledge', 51],
            ['Evals', 'i-lucide-flask-conical', '/almanac/evals', 'Knowledge', 52],
            ['Index generations', 'i-lucide-layers', '/almanac/generations', 'Knowledge', 53],
        ]);

        $labels = array_map(fn (NavItem $item): string => $item->label, app(NavigationRegistry::class)->items(Request::create('/')));

        expect($labels)->toContain('Library', 'Search playground', 'Evals', 'Index generations');
    });

    it('declares three widgets without a resolver, so each sends data: {}', function (): void {
        $widgets = registerAlmanac()->get('almanac')?->widgets ?? [];

        expect(array_map(fn (WidgetDefinition $widget): array => [$widget->key, $widget->label, $widget->icon, [$widget->defaultWidth, $widget->defaultHeight], $widget->resolveData()], $widgets))->toBe([
            ['almanac.library-overview', 'Library overview', 'i-lucide-library', [4, 2], []],
            ['almanac.live-generation', 'Live index generation', 'i-lucide-layers', [4, 2], []],
            ['almanac.latest-eval-run', 'Latest eval run', 'i-lucide-flask-conical', [4, 2], []],
        ])->and(array_keys(app(WidgetRegistry::class)->all()))->toContain('almanac.library-overview', 'almanac.live-generation', 'almanac.latest-eval-run');
    });

    it('declares the search source almanac, run in the layer, and no settings panel or shell action', function (): void {
        $before = app(SearchRegistry::class)->sources(Request::create('/'));

        $integration = registerAlmanac()->get('almanac');

        expect(array_map(fn (SearchSourceDeclaration $source): array => [$source->key, $source->label, $source->icon], $integration->searchSources ?? []))
            ->toBe([['almanac', 'Documents', 'i-lucide-file-text']])
            ->and($integration?->settings)->toBeNull()
            ->and($integration?->actions)->toBe([])
            ->and(app(SearchRegistry::class)->sources(Request::create('/')))->toBe($before);
    });

    it('declares its five screens with their kinds and layer paths', function (): void {
        $screens = registerAlmanac()->get('almanac')?->screens ?? [];

        expect(array_map(fn (ScreenDeclaration $screen): array => [$screen->kind, $screen->path, $screen->subjectType], $screens))->toBe([
            'almanac.library' => ['list', '/almanac/library', null],
            'almanac.document' => ['detail', '/almanac/documents/:document', null],
            'almanac.search' => ['detail', '/almanac/search', null],
            'almanac.evals' => ['list', '/almanac/evals', null],
            'almanac.generations' => ['list', '/almanac/generations', null],
        ]);
    });

    it('writes its declarations to the layer fixture', function (): void {
        registerAlmanac();

        IntegrationFixture::assertMatchesFixture('almanac');
    });
});
