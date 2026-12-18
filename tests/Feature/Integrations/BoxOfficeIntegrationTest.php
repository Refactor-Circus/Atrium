<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Atrium\Domains\Integrations\Data\ScreenDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationRegistry;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;
use RefactorCircus\Atrium\Domains\Navigation\Services\NavigationRegistry;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Domains\Widgets\Services\WidgetRegistry;
use RefactorCircus\Atrium\Tests\Fixtures\Integrations\IntegrationFixture;

/*
 * The BoxOffice integration: BoxOffice's manifest (its own
 * `atrium/src/integration.json`, copied to the fixture manifests) declares
 * five nav items in a "Payments" group, three widgets and six screens, with
 * no search source. BoxOffice ships its API on
 * (`box-office.routes.enabled`), under `box-office`.
 */

beforeEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

afterEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

/**
 * BoxOffice's shipped `routes` config: its API on, under `box-office`.
 *
 * @return array{enabled: bool, prefix: string, middleware: list<string>}
 */
function boxOfficeShippedRoutes(): array
{
    return ['enabled' => true, 'prefix' => 'box-office', 'middleware' => ['api', 'auth:api']];
}

/**
 * BoxOffice installed with its shipped routes, then registered.
 */
function registerBoxOffice(): IntegrationRegistry
{
    IntegrationFixture::installed('box-office');
    config()->set('box-office.routes', boxOfficeShippedRoutes());

    return IntegrationFixture::register();
}

describe('gating', function (): void {
    it('registers with BoxOffice\'s shipped routes, at /box-office, gated by box-office.atrium', function (): void {
        Log::spy();

        $integration = registerBoxOffice()->get('box-office');

        expect($integration)->not->toBeNull()
            ->and($integration?->label)->toBe('BoxOffice')
            ->and($integration?->apiBase)->toBe('/box-office')
            ->and($integration?->features)->toBe(['box-office.atrium']);

        Log::shouldNotHaveReceived('warning');
    });

    it('does not register while box-office.routes.enabled is false, and warns once', function (): void {
        Log::spy();

        IntegrationFixture::installed('box-office');
        config()->set('box-office.routes', [...boxOfficeShippedRoutes(), 'enabled' => false]);

        expect(IntegrationFixture::register()->all())->toBe([]);

        app()->forgetInstance(IntegrationRegistry::class);

        expect(IntegrationFixture::register()->all())->toBe([]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'box-office.routes.enabled')
            && str_contains($message, 'atrium.integrations.box-office.api_base'))->once();
    });

    it('registers nothing while BoxOffice is not installed', function (): void {
        IntegrationFixture::installed();
        config()->set('box-office.routes', boxOfficeShippedRoutes());

        expect(IntegrationFixture::register()->all())->toBe([]);
    });

    it('registers nothing while the integration is disabled', function (mixed $enabled): void {
        config()->set('atrium.integrations.box-office.enabled', $enabled);

        expect(registerBoxOffice()->all())->toBe([]);
    })->with([
        'false' => [false],
        'the string "false"' => ['false'],
    ]);

    it('takes atrium.integrations.box-office.api_base over its route prefix', function (): void {
        config()->set('atrium.integrations.box-office.api_base', 'https://box-office.example.com/api');

        expect(registerBoxOffice()->get('box-office')?->apiBase)->toBe('https://box-office.example.com/api');
    });
});

describe('declarations', function (): void {
    it('declares five nav items in a Payments group', function (): void {
        $navigation = registerBoxOffice()->get('box-office')?->navigation ?? [];

        expect(array_map(fn (NavItem $item): array => [$item->label, $item->icon, $item->resolveUrl(), $item->group, $item->sort], $navigation))->toBe([
            ['Payments', 'i-lucide-credit-card', '/box-office/payments', 'Payments', 50],
            ['Payment methods', 'i-lucide-wallet', '/box-office/methods', 'Payments', 51],
            ['Webhook inbox', 'i-lucide-inbox', '/box-office/gateway-events', 'Payments', 52],
            ['Follow-ups', 'i-lucide-list-checks', '/box-office/follow-ups', 'Payments', 53],
            ['Recovery runs', 'i-lucide-life-buoy', '/box-office/recoveries', 'Payments', 54],
        ]);

        $labels = array_map(fn (NavItem $item): string => $item->label, app(NavigationRegistry::class)->items(Request::create('/')));

        expect($labels)->toContain('Payments', 'Payment methods', 'Webhook inbox', 'Follow-ups', 'Recovery runs');
    });

    it('declares three widgets without a resolver, so each sends data: {}', function (): void {
        $widgets = registerBoxOffice()->get('box-office')?->widgets ?? [];

        expect(array_map(fn (WidgetDefinition $widget): array => [$widget->key, $widget->label, $widget->icon, [$widget->defaultWidth, $widget->defaultHeight], $widget->resolveData()], $widgets))->toBe([
            ['box-office.awaiting-capture', 'Awaiting capture', 'i-lucide-hand-coins', [4, 2], []],
            ['box-office.webhook-failures', 'Webhook failures', 'i-lucide-inbox', [4, 2], []],
            ['box-office.follow-ups-attention', 'Follow-ups needing attention', 'i-lucide-list-checks', [4, 2], []],
        ])->and(array_keys(app(WidgetRegistry::class)->all()))->toContain('box-office.awaiting-capture', 'box-office.webhook-failures', 'box-office.follow-ups-attention');
    });

    it('declares no search source, settings panel or shell action', function (): void {
        $integration = registerBoxOffice()->get('box-office');

        expect($integration?->searchSources)->toBe([])
            ->and($integration?->settings)->toBeNull()
            ->and($integration?->actions)->toBe([]);
    });

    it('declares its six screens with their kinds and layer paths', function (): void {
        $screens = registerBoxOffice()->get('box-office')?->screens ?? [];

        expect(array_map(fn (ScreenDeclaration $screen): array => [$screen->kind, $screen->path, $screen->subjectType], $screens))->toBe([
            'box-office.payments' => ['list', '/box-office/payments', null],
            'box-office.payment' => ['detail', '/box-office/payments/:payment', null],
            'box-office.methods' => ['list', '/box-office/methods', null],
            'box-office.gateway-events' => ['list', '/box-office/gateway-events', null],
            'box-office.follow-ups' => ['list', '/box-office/follow-ups', null],
            'box-office.recoveries' => ['list', '/box-office/recoveries', null],
        ]);
    });

    it('writes its declarations to the layer fixture', function (): void {
        registerBoxOffice();

        IntegrationFixture::assertMatchesFixture('box-office');
    });
});
