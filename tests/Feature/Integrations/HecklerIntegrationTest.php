<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Atrium\Domains\Integrations\Data\ScreenDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Data\ShellActionDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationRegistry;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;
use RefactorCircus\Atrium\Domains\Navigation\Services\NavigationRegistry;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;
use RefactorCircus\Atrium\Tests\Fixtures\Integrations\IntegrationFixture;

/*
 * The Heckler integration: Heckler's manifest (its own
 * `atrium/src/integration.json`, copied to the fixture manifests) declares a
 * Feedback nav item, the `heckler.send` widget and shell action, and the
 * reports list and detail screens, the list's options reading Heckler's
 * submission and attachment config and the type labels from
 * `atrium.integrations.heckler.types`. Heckler ships its API on, under
 * `api/heckler`.
 */

beforeEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

afterEach(function (): void {
    IntegrationFixture::forgetWarnings();
});

/**
 * Heckler's shipped `routes` config: its API on, under `api/heckler`.
 *
 * @return array{enabled: bool, prefix: string, middleware: list<string>}
 */
function hecklerShippedRoutes(): array
{
    return ['enabled' => true, 'prefix' => 'api/heckler', 'middleware' => ['api', 'auth:api']];
}

/**
 * Heckler installed with its shipped routes, then registered.
 */
function registerHeckler(): IntegrationRegistry
{
    IntegrationFixture::installed('heckler');
    config()->set('heckler.routes', hecklerShippedRoutes());

    return IntegrationFixture::register();
}

describe('gating', function (): void {
    it('registers with Heckler\'s shipped routes, at /api/heckler, gated by heckler.atrium', function (): void {
        Log::spy();

        $integration = registerHeckler()->get('heckler');

        expect($integration)->not->toBeNull()
            ->and($integration?->label)->toBe('Heckler')
            ->and($integration?->apiBase)->toBe('/api/heckler')
            ->and($integration?->features)->toBe(['heckler.atrium']);

        Log::shouldNotHaveReceived('warning');
    });

    it('does not register while heckler.routes.enabled is false, and warns once', function (): void {
        Log::spy();

        IntegrationFixture::installed('heckler');
        config()->set('heckler.routes', [...hecklerShippedRoutes(), 'enabled' => false]);

        expect(IntegrationFixture::register()->all())->toBe([]);

        app()->forgetInstance(IntegrationRegistry::class);

        expect(IntegrationFixture::register()->all())->toBe([]);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'heckler.routes.enabled')
            && str_contains($message, 'atrium.integrations.heckler.api_base'))->once();
    });

    it('registers nothing while Heckler is not installed or the integration is disabled', function (): void {
        IntegrationFixture::installed();
        config()->set('heckler.routes', hecklerShippedRoutes());

        expect(IntegrationFixture::register()->all())->toBe([]);

        config()->set('atrium.integrations.heckler.enabled', 'false');

        expect(registerHeckler()->all())->toBe([]);
    });
});

describe('declarations', function (): void {
    it('declares the Feedback nav item', function (): void {
        $navigation = registerHeckler()->get('heckler')?->navigation ?? [];

        expect(array_map(fn (NavItem $item): array => [$item->label, $item->icon, $item->resolveUrl(), $item->group, $item->sort], $navigation))->toBe([
            ['Feedback', 'i-lucide-message-square-warning', '/heckler/reports', 'Heckler', 80],
        ]);

        $labels = array_map(fn (NavItem $item): string => $item->label, app(NavigationRegistry::class)->items(Request::create('/')));

        expect($labels)->toContain('Feedback');
    });

    it('declares the heckler.send widget with its size and minimum size, sending data: {}', function (): void {
        $widgets = registerHeckler()->get('heckler')?->widgets ?? [];

        expect(array_map(fn (WidgetDefinition $widget): array => [
            $widget->key, $widget->label, $widget->icon,
            [$widget->defaultWidth, $widget->defaultHeight], [$widget->minWidth, $widget->minHeight], $widget->resolveData(),
        ], $widgets))->toBe([
            ['heckler.send', 'Send feedback', 'i-lucide-message-square-plus', [4, 4], [3, 3], []],
        ]);
    });

    it('declares the heckler.send shell action, its component defaulting to the key', function (): void {
        $actions = registerHeckler()->get('heckler')?->actions ?? [];

        expect(array_map(fn (ShellActionDeclaration $action): array => [$action->key, $action->label, $action->icon, $action->component], $actions))->toBe([
            ['heckler.send', 'Send feedback', 'i-lucide-message-square-plus', 'heckler.send'],
        ]);
    });

    it('declares no search source or settings panel', function (): void {
        $integration = registerHeckler()->get('heckler');

        expect($integration?->searchSources)->toBe([])
            ->and($integration?->settings)->toBeNull();
    });

    it('declares the reports list and detail screens', function (): void {
        $screens = registerHeckler()->get('heckler')?->screens ?? [];

        expect(array_map(fn (ScreenDeclaration $screen): array => [$screen->kind, $screen->path, $screen->subjectType], $screens))->toBe([
            'heckler.reports' => ['list', '/heckler/reports', null],
            'heckler.report' => ['detail', '/heckler/reports/:report', null],
        ]);
    });

    it('sends the list\'s defaults while Heckler\'s config is absent', function (): void {
        expect(registerHeckler()->get('heckler')?->screens['heckler.reports']->options)->toBe([
            'types' => ['bug' => 'Bug', 'idea' => 'Idea', 'question' => 'Question', 'praise' => 'Praise', 'other' => 'Other'],
            'default_type' => 'other',
            'message_min_length' => 10,
            'message_max_length' => 5000,
            'attachments' => false,
            'max_files' => 3,
        ]);
    });

    it('reads the type labels from atrium.integrations.heckler.types and the limits from Heckler\'s config', function (): void {
        config()->set('atrium.integrations.heckler.types', ['bug' => 'Defect', 'idea' => 'Suggestion']);
        config()->set('heckler.submissions', ['default_type' => 'bug', 'message_min_length' => 20, 'message_max_length' => 2000]);
        config()->set('heckler.attachments', ['enabled' => true, 'max_files' => 5]);

        expect(registerHeckler()->get('heckler')?->screens['heckler.reports']->options)->toBe([
            'types' => ['bug' => 'Defect', 'idea' => 'Suggestion'],
            'default_type' => 'bug',
            'message_min_length' => 20,
            'message_max_length' => 2000,
            'attachments' => true,
            'max_files' => 5,
        ]);
    });

    it('writes its declarations to the layer fixture', function (): void {
        registerHeckler();

        IntegrationFixture::assertMatchesFixture('heckler');
    });
});
