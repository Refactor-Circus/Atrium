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
 * The Callsheet integration: Callsheet's manifest (its own
 * `atrium/src/integration.json`, copied to the fixture manifests) declares
 * two nav items in a "Contacts" group, three widgets, one search source and
 * seven screens whose purpose options read Callsheet's config. Callsheet
 * ships its API on (`callsheet.routes.enabled`), under `callsheet`.
 */

beforeEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

afterEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

/**
 * Callsheet's shipped `routes` config: its API on, under `callsheet`.
 *
 * @return array{enabled: bool, prefix: string, middleware: list<string>}
 */
function callsheetShippedRoutes(): array
{
    return ['enabled' => true, 'prefix' => 'callsheet', 'middleware' => ['api', 'auth:api']];
}

/**
 * Callsheet installed with its shipped routes, then registered.
 */
function registerCallsheet(): IntegrationRegistry
{
    IntegrationFixture::installed('callsheet');
    config()->set('callsheet.routes', callsheetShippedRoutes());

    return IntegrationFixture::register();
}

describe('gating', function (): void {
    it('registers with Callsheet\'s shipped routes, at /callsheet, gated by callsheet.atrium', function (): void {
        Log::spy();

        $integration = registerCallsheet()->get('callsheet');

        expect($integration)->not->toBeNull()
            ->and($integration?->label)->toBe('Callsheet')
            ->and($integration?->apiBase)->toBe('/callsheet')
            ->and($integration?->features)->toBe(['callsheet.atrium']);

        Log::shouldNotHaveReceived('warning');
    });

    it('does not register while callsheet.routes.enabled is false, and warns once', function (): void {
        Log::spy();

        IntegrationFixture::installed('callsheet');
        config()->set('callsheet.routes', [...callsheetShippedRoutes(), 'enabled' => false]);

        expect(IntegrationFixture::register()->all())->toBe([]);

        app()->forgetInstance(IntegrationRegistry::class);

        expect(IntegrationFixture::register()->all())->toBe([]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'callsheet.routes.enabled')
            && str_contains($message, 'atrium.integrations.callsheet.api_base'))->once();
    });

    it('registers nothing while Callsheet is not installed', function (): void {
        IntegrationFixture::installed();
        config()->set('callsheet.routes', callsheetShippedRoutes());

        expect(IntegrationFixture::register()->all())->toBe([]);
    });

    it('registers nothing while the integration is disabled', function (mixed $enabled): void {
        config()->set('atrium.integrations.callsheet.enabled', $enabled);

        expect(registerCallsheet()->all())->toBe([]);
    })->with([
        'false' => [false],
        'the string "false"' => ['false'],
    ]);

    it('takes atrium.integrations.callsheet.api_base over its route prefix', function (): void {
        config()->set('atrium.integrations.callsheet.api_base', 'https://contacts.example.com/api');

        expect(registerCallsheet()->get('callsheet')?->apiBase)->toBe('https://contacts.example.com/api');
    });
});

describe('declarations', function (): void {
    it('declares two nav items in a Contacts group', function (): void {
        $navigation = registerCallsheet()->get('callsheet')?->navigation ?? [];

        expect(array_map(fn (NavItem $item): array => [$item->label, $item->icon, $item->resolveUrl(), $item->group, $item->sort], $navigation))->toBe([
            ['Contacts', 'i-lucide-contact', '/callsheet/contacts', 'Contacts', 40],
            ['Addresses', 'i-lucide-map-pin', '/callsheet/addresses', 'Contacts', 41],
        ]);

        $labels = array_map(fn (NavItem $item): string => $item->label, app(NavigationRegistry::class)->items(Request::create('/')));

        expect($labels)->toContain('Contacts', 'Addresses');
    });

    it('declares three widgets without a resolver, so each sends data: {}', function (): void {
        $widgets = registerCallsheet()->get('callsheet')?->widgets ?? [];

        expect(array_map(fn (WidgetDefinition $widget): array => [$widget->key, $widget->label, $widget->icon, [$widget->defaultWidth, $widget->defaultHeight], $widget->resolveData()], $widgets))->toBe([
            ['callsheet.contacts-by-scope', 'Contacts by scope', 'i-lucide-users', [4, 2], []],
            ['callsheet.recent-changes', 'Recent changes', 'i-lucide-clock', [4, 2], []],
            ['callsheet.addresses-needing-attention', 'Addresses needing attention', 'i-lucide-map-pin-x', [4, 2], []],
        ])->and(array_keys(app(WidgetRegistry::class)->all()))->toContain('callsheet.contacts-by-scope', 'callsheet.recent-changes', 'callsheet.addresses-needing-attention');
    });

    it('declares the search source callsheet, run in the layer, and no settings panel', function (): void {
        $before = app(SearchRegistry::class)->sources(Request::create('/'));

        $integration = registerCallsheet()->get('callsheet');

        expect(array_map(fn (SearchSourceDeclaration $source): array => [$source->key, $source->label, $source->icon], $integration->searchSources ?? []))
            ->toBe([['callsheet', 'Contacts', 'i-lucide-contact']])
            ->and($integration?->settings)->toBeNull()
            ->and(app(SearchRegistry::class)->sources(Request::create('/')))->toBe($before);
    });

    it('declares its seven screens with their kinds and layer paths', function (): void {
        $screens = registerCallsheet()->get('callsheet')?->screens ?? [];

        expect(array_map(fn (ScreenDeclaration $screen): array => [$screen->kind, $screen->path, $screen->subjectType], $screens))->toBe([
            'callsheet.contacts' => ['list', '/callsheet/contacts', null],
            'callsheet.contact-new' => ['detail', '/callsheet/contacts/new', null],
            'callsheet.contact' => ['detail', '/callsheet/contacts/:contact', null],
            'callsheet.address-new' => ['detail', '/callsheet/contacts/:contact/addresses/new', null],
            'callsheet.address' => ['detail', '/callsheet/addresses/:address', null],
            'callsheet.addresses' => ['list', '/callsheet/addresses', null],
            'callsheet.interchange' => ['detail', '/callsheet/interchange', null],
        ]);
    });

    it('sends the purpose defaults while Callsheet\'s config is absent, and reads them from it, unique', function (): void {
        $options = registerCallsheet()->get('callsheet')?->screens['callsheet.contact']->options;

        expect($options)->toBe([
            'address_purposes' => ['shipping', 'billing'],
            'contact_point_purposes' => ['home', 'work', 'mobile', 'fax', 'sms', 'main'],
        ]);

        app()->forgetInstance(IntegrationRegistry::class);
        config()->set('callsheet.purposes', ['addresses' => ['warehouse', 'warehouse', 'billing'], 'contact_points' => ['work']]);

        expect(registerCallsheet()->get('callsheet')?->screens['callsheet.addresses']->options)->toBe(['address_purposes' => ['warehouse', 'billing']]);
    });

    it('writes its declarations to the layer fixture', function (): void {
        registerCallsheet();

        IntegrationFixture::assertMatchesFixture('callsheet');
    });
});
