<?php

declare(strict_types=1);

/*
 * The documentation promises of Atrium 2 (AC 23 and 25, D-079 to D-087), as
 * Atrium 2.1 changed them (Passport auth, D-008 and D-015; the Nuxt build and
 * shared API 2.0, D-009): the README covers installing, the auth of the page
 * and its API, and the front end Atrium serves with its modules; the README and the Boost
 * skill explain screen extensions as JSON plus components a module
 * registers; the agent docs describe the API + page + modules model; none of
 * them still teaches the removed Blade UI, the replaced Nuxt layer or the
 * history screen that moved to Keen. The suite integrations (AC 76) follow
 * further down.
 */

/**
 * A level-two section of a Markdown file: from its heading up to the next one.
 */
function docsSection(string $path, string $heading): string
{
    $markdown = (string) file_get_contents($path);

    if (preg_match('/^## '.preg_quote($heading, '/').'\R(.*?)(?=^## |\z)/ms', $markdown, $matches) !== 1) {
        return '';
    }

    return $matches[1];
}

function docsPath(string $path): string
{
    return dirname(__DIR__, 2).'/'.$path;
}

it('documents installing Atrium', function (): void {
    expect(docsSection(docsPath('README.md'), 'Installation'))->not->toBe('')
        ->toContain('composer require refactor-circus/atrium')
        ->toContain('php artisan atrium:install')
        // Atrium only publishes its migrations, and Keen's are published too.
        ->toContain('php artisan vendor:publish --tag="atrium-migrations"')
        ->toContain('php artisan vendor:publish --tag="keen-migrations"')
        ->toContain('php artisan migrate')
        // Passport's own install is the only other host step (AC 5, D-008).
        ->toContain('php artisan passport:install')
        ->toContain('HasApiTokens')
        ->toContain('viewAtrium')
        ->toContain('AtriumUser')
        ->toContain('/atrium')
        ->toContain('atrium/api');
});

it('documents the Passport auth of the page and its API (D-008, D-015)', function (): void {
    expect(docsSection(docsPath('README.md'), 'Authentication'))->not->toBe('')
        // The API runs Passport's guard; the page runs the session and sets
        // Passport's cookie, so the front end needs no token of its own.
        ->toContain("'api', 'auth:api', Authorize::class")
        ->toContain("'web', 'auth', Authorize::class")
        ->toContain('php artisan passport:install')
        ->toContain("'driver' => 'passport'")
        ->toContain('HasApiTokens')
        ->toContain('CreateFreshApiToken')
        ->toContain('laravel_token')
        ->toContain('X-CSRF-TOKEN')
        ->toContain('401')
        ->toContain('auth:sanctum')
        ->toContain('auth:api')
        ->toContain('Authorize::class')
        // Cookie auth needs CORS and CSRF.
        ->toContain('CORS')
        ->toContain('CSRF')
        ->toContain('supports_credentials')
        ->toContain('/sanctum/csrf-cookie')
        ->toContain("credentials: 'include'")
        // Token auth sends the Authorization header; the host stores the token.
        ->toContain('`Authorization` header')
        ->toContain('Bearer')
        ->toContain('Atrium never reads or writes it')
        // The auth adapter and its 401 hook.
        ->toContain('useAtrium().auth(')
        ->toContain('onUnauthorized');
});

it('warns about the local gate fallback', function (): void {
    expect(docsSection(docsPath('README.md'), 'Authentication'))
        ->toContain('APP_ENV=local')
        ->toContain('any authenticated user')
        ->toContain('staging');
});

it('documents the front end and its modules', function (): void {
    expect(docsSection(docsPath('README.md'), 'The front end'))->not->toBe('')
        // The page and its files (D-079, D-081).
        ->toContain('atrium::app')
        ->toContain('client_path')
        ->toContain('/vendor/atrium/{owner}/{version}/{path}')
        ->toContain('atrium.client.enabled')
        // The module contract (D-082 to D-084).
        ->toContain('defineAtriumModule(')
        ->toContain('extra.atrium')
        ->toContain('atrium:discover')
        ->toContain('Atrium::module(')
        ->toContain('Atrium::script(')
        ->toContain('Atrium::style(')
        ->toContain('atrium.scripts')
        ->toContain('MODULES.md')
        // The shared modules and the SDK: shared API 2.0, the v2.1 SDK (D-009).
        ->toContain('ATRIUM_SHARED_API')
        ->toContain('`2.0`')
        ->toContain('@refactor-circus/atrium/ui')
        ->toContain('github:refactor-circus/atrium#v2.1.0&path:ui/sdk')
        ->not->toContain('#v2.0.0&path:ui/sdk')
        ->toContain('atriumModule(')
        // Built with Nuxt 4, still served by the one page (AC 2, AC 4).
        ->toContain('Nuxt 4')
        ->toContain('ssr: false')
        ->toContain('window.__NUXT__')
        ->toContain('#__nuxt')
        ->toContain('pnpm -C ui build')
        // Icons (D-010) and locales (D-003, D-011).
        ->toContain('i-lucide-')
        ->toContain('addAtriumIcons(')
        ->toContain('atrium.icons.remote')
        ->toContain('locale')
        // Version skew (D-004).
        ->toContain('api_version');
});

/*
 * Atrium 2.1 (AC 13, 17 to 21, 23 to 25, 27): the README documents the MCP
 * server (its config key and route path), sharing and global dashboards,
 * clone, widget settings and the uuid routes; the Boost skill and MODULES.md
 * follow.
 */

it('documents the MCP server: its config key and route path (AC 13)', function (): void {
    expect(docsSection(docsPath('README.md'), 'MCP server'))->not->toBe('')
        ->toContain('`atrium.mcp`')
        ->toContain('`atrium.mcp.web.enabled`')
        ->toContain('ATRIUM_MCP_WEB_ENABLED')
        ->toContain('`atrium.mcp.web.route`')
        ->toContain('`'.config('atrium.mcp.web.route').'`')
        ->toContain('`atrium.mcp.web.middleware`')
        ->toContain("['api', 'auth:api', Authorize::class]")
        ->toContain('`atrium.mcp.local.enabled`')
        ->toContain('php artisan mcp:start atrium')
        ->toContain('Mcp::oauthRoutes()')
        ->toContain('php artisan passport:install')
        // One tool per route, named after it, acting as the route does.
        ->toContain('atrium-dashboards-show')
        ->toContain('atrium-dashboards-shares-store')
        ->toContain('Parity::check()')
        ->toContain('isError')
        ->toContain('`forbidden`')
        ->toContain('`not_found`')
        ->toContain('`validation`')
        ->toContain('`conflict`')
        ->toContain('widgets.0.settings.limit')
        ->toContain('outputSchema')
        ->toContain('#[IsReadOnly]')
        ->toContain('#[IsDestructive]')
        ->toContain('#[IsIdempotent]');
});

it('documents sharing and global dashboards', function (): void {
    expect(docsSection(docsPath('README.md'), 'Sharing and global dashboards'))->not->toBe('')
        // Who sees and edits what (AC 17).
        ->toContain('`owner`')
        ->toContain('`edit`')
        ->toContain('`view`')
        ->toContain('404')
        // The share routes and their fields (AC 19, D-003, D-014).
        ->toContain('`atrium.dashboards.shares.index`')
        ->toContain('`atrium.dashboards.shares.store`')
        ->toContain('`atrium.dashboards.shares.update`')
        ->toContain('`atrium.dashboards.shares.destroy`')
        ->toContain('audience_type')
        ->toContain('audience_id')
        ->toContain('label')
        ->toContain('201')
        // Audiences (AC 16).
        ->toContain('`atrium.audiences.types`')
        ->toContain('`atrium.audiences.resolver`')
        ->toContain('ResolvesAudiences')
        ->toContain('UserAudienceResolver')
        ->toContain('once per request')
        ->toContain('deleted')
        // Global dashboards (AC 18).
        ->toContain('`is_global`')
        ->toContain('`atrium.abilities.manage_global_dashboards`')
        ->toContain('`manageAtriumGlobalDashboards`')
        ->toContain('Gate::define(')
        // The payload and the default dashboard (AC 20, AC 21).
        ->toContain('`owned`')
        ->toContain('`permission`')
        ->toContain('`atrium.dashboards.default`');
});

it('documents cloning a dashboard (AC 23)', function (): void {
    expect(docsSection(docsPath('README.md'), 'Cloning a dashboard'))->not->toBe('')
        ->toContain('`atrium.dashboards.clone`')
        ->toContain('POST dashboards/{dashboard:uuid}/clone')
        ->toContain('(copy)')
        ->toContain('201')
        ->toContain('Shares are not copied');
});

it('documents widget settings (AC 24, AC 25)', function (): void {
    expect(docsSection(docsPath('README.md'), 'Widget settings'))->not->toBe('')
        ->toContain('->settings([')
        ->toContain('->defaults([')
        ->toContain('widgets.{i}.settings.{key}')
        ->toContain('422')
        ->toContain('`defaults`')
        ->toContain('{key, required}')
        ->toContain('never stored');
});

it('lists the v2.1 routes by uuid in the API table', function (string $route): void {
    expect(docsSection(docsPath('README.md'), 'The API'))->toContain($route);
})->with([
    '`atrium.dashboards.clone`',
    '`atrium.dashboards.shares.index`',
    '`atrium.dashboards.shares.store`',
    '`atrium.dashboards.shares.update`',
    '`atrium.dashboards.shares.destroy`',
    '`GET dashboards/{dashboard:uuid}`',
    '`PUT dashboards/{dashboard:uuid}/layout`',
]);

it('names dashboards by uuid, never by slug (D-006)', function (string $path): void {
    expect((string) file_get_contents(docsPath($path)))
        ->not->toContain('{dashboard:slug}')
        ->not->toContain('->slug');
})->with(['README.md', 'resources/boost/skills/atrium-development/SKILL.md']);

it('lists the Mcp domain in the package layout', function (): void {
    expect(docsSection(docsPath('README.md'), 'Package layout'))
        ->toContain('| `Mcp` |')
        ->toContain('AtriumServer');
});

it('teaches Atrium 2.1 in the Boost skill', function (): void {
    expect((string) file_get_contents(docsPath('resources/boost/skills/atrium-development/SKILL.md')))
        ->toContain('php artisan passport:install')
        ->toContain("['api', 'auth:api', Authorize::class]")
        ->toContain('atrium.mcp.web.enabled')
        ->toContain('atrium.authorization.enabled')
        ->toContain('atrium.audiences')
        ->toContain('manageAtriumGlobalDashboards')
        ->toContain('atrium.dashboards.clone')
        ->toContain('->settings(')
        ->toContain('github:refactor-circus/atrium#v2.1.0&path:ui/sdk')
        ->not->toContain('#v2.0.0&path:ui/sdk')
        ->not->toContain('is_shared')
        ->not->toContain('marked shared');
});

it('notes shared API 2.0 in MODULES.md (D-009)', function (): void {
    expect(docsSection(docsPath('MODULES.md'), 'The contract'))
        ->toContain('`ATRIUM_SHARED_API` = `2.0`')
        ->toContain('1.x')
        ->toContain('github:refactor-circus/atrium#v2.1.0&path:ui/sdk')
        ->not->toContain('#v2.0.0&path:ui/sdk');
});

it('records the v2.1 departures in standards-feedback.md (AC 28)', function (): void {
    $feedback = (string) file_get_contents(docsPath('docs/agent/standards-feedback.md'));

    expect($feedback)->toContain('2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash');

    preg_match_all('/^\| [^\n]*2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash[^\n]*$/m', $feedback, $rows);

    expect(implode("\n", $rows[0]))
        ->toContain('| atrium/components |')
        ->toContain('stale')
        ->toContain('| models/stored-identifiers |')
        ->toContain('uuid')
        ->toContain('D-006');
});

/**
 * The "Screen extensions" section of the README and the Boost skill.
 */
dataset('screen extension docs', [
    'README' => docsPath('README.md'),
    'Boost skill' => docsPath('resources/boost/skills/atrium-development/SKILL.md'),
]);

it('documents screen extensions', function (string $path): void {
    $section = docsSection($path, 'Screen extensions');

    expect($section)->not->toBe('')
        ->and($section)->toContain('boot()')
        ->and($section)->toContain('403')
        ->and($section)->toContain('vendor.key')
        ->and($section)->toContain('Keystone')
        ->and($section)->toContain('config');
})->with('screen extension docs');

it('documents every part of the registry', function (string $path): void {
    $section = docsSection($path, 'Screen extensions');

    expect($section)
        // Registration examples: a tab, a section, a row section, a wildcard,
        // and the host's declaration.
        ->toContain('->tab(')
        ->toContain('->section(')
        ->toContain("'row.actions'")
        ->toContain("->section('*'")
        ->toContain('Screen::standard(')
        // Closures receive the screen last; wildcard closures return early.
        ->toContain('Screen $screen')
        ->toContain('$screen->key')
        // What renders around an open registered tab.
        ->toContain('header.actions')
        // Rendered on the client: the component key, the module that
        // registers it, and the JSON payload.
        ->toContain('->component(')
        ->toContain('defineAtriumModule(')
        ->toContain('ResolvedScreenResource')
        // Duplicates per environment and across targets.
        ->toContain('production')
        ->toContain('{package}.*')
        // The suite rule and the config-defaults pattern.
        ->toContain('suggest');
})->with('screen extension docs');

it('teaches nothing of the removed Blade UI', function (string $path): void {
    expect((string) file_get_contents($path))
        ->not->toContain('x-atrium::')
        ->not->toContain('->view(')
        ->not->toContain('Icons::svg')
        ->not->toContain('AtriumStyles')
        ->not->toContain('Atrium::css(')
        ->not->toContain('Atrium::stylesheet(')
        ->not->toContain('build:css')
        ->not->toContain('test:browser')
        ->not->toContain('atrium.path')
        ->not->toContain('loadDashboardRoutesFrom')
        ->not->toContain('resources/css/atrium.css');
})->with([
    'README' => docsPath('README.md'),
    'Boost skill' => docsPath('resources/boost/skills/atrium-development/SKILL.md'),
    'CLAUDE.md' => docsPath('CLAUDE.md'),
    'components standard' => docsPath('docs/agent/standards/atrium/components.md'),
    'domains standard' => docsPath('docs/agent/standards/atrium/domains.md'),
]);

it('teaches nothing of the replaced Nuxt layer', function (string $path): void {
    expect((string) file_get_contents($path))
        ->not->toContain('nuxt/layer')
        ->not->toContain('nuxt/playground')
        ->not->toContain('defineNuxtPlugin')
        ->not->toContain('definePageMeta')
        ->not->toContain('runtimeConfig')
        ->not->toContain('pnpm -C nuxt')
        ->not->toContain('composer test:nuxt')
        ->not->toContain('$atrium.')
        ->not->toContain('AuthenticateWorkbenchToken');
})->with([
    'README' => docsPath('README.md'),
    'Boost skill' => docsPath('resources/boost/skills/atrium-development/SKILL.md'),
    'CLAUDE.md' => docsPath('CLAUDE.md'),
    'components standard' => docsPath('docs/agent/standards/atrium/components.md'),
    'integrations standard' => docsPath('docs/agent/standards/atrium/integrations.md'),
]);

it('describes the API, page and modules model in the agent docs', function (string $path, array $phrases): void {
    expect((string) file_get_contents($path))->toContain(...$phrases);
})->with([
    'CLAUDE.md' => [docsPath('CLAUDE.md'), ['ui/sdk', 'composer test:ui', 'atrium::app', 'defineAtriumModule(', 'extra.atrium', 'Iconify', 'JsonData']],
    'components standard' => [docsPath('docs/agent/standards/atrium/components.md'), ['ui/sdk', 'defineAtriumModule(', 'widgets', 'extensions', 'settingsPanels', 'component', 'Nuxt UI', 'Iconify']],
    'domains standard' => [docsPath('docs/agent/standards/atrium/domains.md'), ['loadApiRoutesFrom()', 'atrium.routes.prefix', 'atrium.plugins.{key}.', 'Resources/', 'Http/Resources/']],
    'Boost skill' => [docsPath('resources/boost/skills/atrium-development/SKILL.md'), ['atrium.routes.middleware', 'defineAtriumModule(', 'extra.atrium', 'client_path', 'i-lucide-']],
]);

it('mentions no history screen or audit component', function (string $path): void {
    expect((string) file_get_contents($path))
        ->not->toContain('atrium.history')
        ->not->toContain('x-atrium::audit')
        ->not->toContain('audit-trail')
        ->not->toContain('historyNavItem')
        ->not->toContain('history/{package}');
})->with([
    'README' => docsPath('README.md'),
    'Boost skill' => docsPath('resources/boost/skills/atrium-development/SKILL.md'),
    'CLAUDE.md' => docsPath('CLAUDE.md'),
    'domains standard' => docsPath('docs/agent/standards/atrium/domains.md'),
]);

it('lists the Screens domain and drops History', function (string $path): void {
    expect((string) file_get_contents($path))
        ->toContain('`Screens`')
        ->not->toContain('`History`');
})->with([
    'CLAUDE.md' => docsPath('CLAUDE.md'),
    'domains standard' => docsPath('docs/agent/standards/atrium/domains.md'),
]);

it('has an upgrade note for the history removal pointing to Keen', function (): void {
    $changelog = (string) file_get_contents(docsPath('CHANGELOG.md'));

    expect($changelog)
        ->toContain('atrium.history.show')
        ->toContain('HistoryController')
        ->toContain('HistoryServiceProvider')
        ->toContain('Plugin::historyNavItem()')
        ->toContain('x-atrium::audit-trail')
        ->toContain('x-atrium::audit.entries')
        ->toContain('refactor-circus/keen')
        ->toContain('ScreenExtensions');
});

/*
 * The suite integrations (AC 76): the README's "Suite integrations" section
 * covers detection, the API base, Pennant flags, the hook keys, the module
 * routes, each package's client, Atrium's own OpenAPI and client, and the
 * parity departures; the agent docs and the local standard describe them.
 */

it('documents detecting and enabling an integration', function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))->not->toBe('')
        ->toContain('Cortex, Guardian, Impex, Keen, PennantPlus, Polycart, Roster and Showroom')
        ->toContain('integration.json')
        ->toContain('extra.atrium.integration')
        ->toContain('atrium:discover')
        ->toContain('`atrium.integrations.{pkg}.enabled`')
        ->toContain('"false"')
        // Atrium's PHP never loads a package's classes.
        ->toContain('never loads');
});

it('documents the API base and the package APIs on by default behind auth', function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('`atrium.integrations.{pkg}.api_base`')
        ->toContain('`{pkg}.routes.prefix`')
        ->toContain('`{pkg}.routes.enabled`')
        ->toContain('`polycart.routes.enabled`')
        ->toContain('`roster.routes.enabled`')
        ->toContain('auth:sanctum')
        ->toContain('warning')
        ->toContain('atriumClientOptions(');
});

it('documents the Pennant flags and turning an integration off per user', function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('Pennant')
        ->toContain('`atrium.integrations.{pkg}.features`')
        ->toContain('`{pkg}.atrium`')
        ->not->toContain('{Pkg}Feature')
        ->toContain('Feature::for($user)->deactivate(')
        ->toContain('active: false')
        ->toContain('Without Pennant');
});

it('documents each hook key with its default', function (string $phrase): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))->toContain($phrase);
})->with([
    'atrium.integrations.cortex.redirect_domains.screens',
    "'roster.organization' => 'tab'",
    "'roster.user' => 'aside'",
    'atrium.integrations.impex.run_link.screens',
    "'showroom.transfers' => 'row.actions'",
    'atrium.integrations.keen.history',
    "'exclude' => ['keen.*', 'atrium.*']",
    "'tabs' => ['roster.organization' => ['scope' => true]]",
    "'sort' => 90",
    'atrium.integrations.showroom.transfers.flow_prefix',
    "'showroom:'",
]);

it('documents the module routes of every integration', function (string $pkg): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))->toContain('`/'.$pkg.'/');
})->with(['cortex', 'guardian', 'impex', 'keen', 'pennantplus', 'polycart', 'roster', 'showroom']);

it('documents the screen route, the unavailable page and page overrides', function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('`atrium.screens.show`')
        ->toContain('AtriumIntegrationUnavailable')
        ->toContain('/roster/invitations/:token')
        ->toContain('public: true')
        ->toContain('same path');
});

it("documents each package's own module and client (D-089)", function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('extra.atrium')
        ->toContain('atrium/src/routes.ts')
        ->toContain('schema.d.ts')
        ->toContain('useAtriumIntegration(')
        ->toContain('atriumClientOptions(')
        ->toContain('D-089')
        ->not->toContain('sync:clients')
        ->not->toContain('ui/modules');
});

it('stages no suite module and vendors no package client (D-089)', function (string $path): void {
    expect((string) file_get_contents(docsPath($path)))
        ->not->toContain('ui/modules')
        ->not->toContain('sync:clients')
        ->not->toContain('VendoredClientsTest');
})->with(['README.md', 'MODULES.md', 'resources/boost/skills/atrium-development/SKILL.md', 'docs/agent/standards/atrium/domains.md', 'ui/package.json', 'ui/pnpm-workspace.yaml', '.github/workflows/ui.yml']);

it('turns MODULES.md into the guide to writing a module, with the eight packages as examples (D-089)', function (): void {
    $modules = (string) file_get_contents(docsPath('MODULES.md'));

    expect(docsSection(docsPath('MODULES.md'), 'Writing a module'))->not->toBe('')
        ->toContain('ATRIUM_SUITE_PATH')
        ->toContain('extra.atrium')
        ->toContain('atriumModule(')
        ->and($modules)->not->toContain('Phase 2')
        ->not->toContain('staged');

    foreach (['Cortex', 'Guardian', 'Impex', 'Keen', 'PennantPlus', 'Polycart', 'Roster', 'Showroom'] as $package) {
        expect(docsSection(docsPath('MODULES.md'), 'Writing a module'))->toContain('| '.$package.' |');
    }
});

it('documents the integration manifest: the contract, the writing step and the schema (D-090)', function (): void {
    $modules = (string) file_get_contents(docsPath('MODULES.md'));

    expect(docsSection(docsPath('MODULES.md'), 'The contract'))->not->toBe('')
        ->toContain('### 8. The integration manifest')
        ->toContain('@refactor-circus/atrium/schema/integration.schema.json')
        ->toContain('$config')
        ->toContain('$screen')
        ->toContain('$subject_scope')
        ->toContain('`map`')
        ->toContain('`lists`')
        ->toContain('`targets`')
        ->toContain('`options`')
        ->and(docsSection(docsPath('MODULES.md'), 'Writing a module'))
        ->toContain('src/integration.json')
        ->toContain('expectIntegrationManifest(')
        ->toContain('"integration": "dist/atrium/integration.json"')
        ->and($modules)->not->toContain('src/Integrations/{Pkg}')
        ->and(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('### Integration manifests')
        ->toContain('Atrium::integration(')
        ->toContain('InvalidIntegrationException')
        ->toContain('lang/{locale}.json');
});

it('documents the workbench loading the sibling checkouts\' modules', function (): void {
    expect((string) file_get_contents(docsPath('README.md')))
        ->toContain('ATRIUM_SUITE_PATH=/path/to/checkouts composer serve')
        ->toContain('fallback cards');
});

it("documents Atrium's own OpenAPI document and client", function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('openapi.json')
        ->toContain('composer openapi:export')
        ->toContain('pnpm -C ui generate:client')
        ->toContain('useAtriumClient()')
        ->toContain('OpenApiTest');
});

it('documents the parity departures', function (): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))
        ->toContain('D-031')
        ->toContain('D-032')
        ->toContain('permission')
        ->toContain('Operator mode')
        ->toContain('CHANGELOG');
});

/*
 * The Guardian integration (AC 100): turning on Guardian's API behind auth,
 * `scope_types`, the two-factor and session middleware with the challenge
 * and setup pages, the deadline header through CORS, token drivers and the
 * 501 state, passkeys, the hook keys with their defaults, and the modules'
 * `responseHandlers`; the agent docs, the local standard and the pull
 * request template follow.
 */

it('documents the Guardian integration', function (string $phrase): void {
    expect(docsSection(docsPath('README.md'), 'Suite integrations'))->toContain($phrase);
})->with([
    '`guardian.routes.enabled`',
    '`atrium.integrations.guardian.scope_types`',
    'guardian.adopt.scope_types',
    '`guardian.two-factor`',
    '`guardian.session`',
    '/guardian/two-factor/challenge',
    '/guardian/two-factor/setup',
    'Guardian-Two-Factor-Deadline',
    'exposed_headers',
    '`guardian.tokens.driver`',
    '501',
    'web-auth/webauthn-lib',
    'HTTPS',
    '`guardian.two_factor.passkeys.rp_id`',
    '`atrium.integrations.guardian.screens`',
    "'roster.organization' => ['guardian.access', 'guardian.sso', 'guardian.scim']",
    "'roster.user' => ['guardian.access', 'guardian.user-security', 'aside' => 'guardian.sso-identities']",
    'responseHandlers',
    '`guardian.scim.prefix`',
]);

it('describes Guardian in the agent docs and the integrations standard', function (string $path, array $phrases): void {
    expect((string) file_get_contents($path))->toContain(...$phrases);
})->with([
    'CLAUDE.md' => [docsPath('CLAUDE.md'), ['Guardian', 'RefactorCircus\\{Almanac,BoxOffice,Callsheet,Cortex,Dromedary,Guardian,', 'responseHandler(', 'public: true']],
    'integrations standard' => [docsPath('docs/agent/standards/atrium/integrations.md'), ['Guardian', 'responseHandler(', 'public: true', 'roles and permissions']],
    'Boost skill' => [docsPath('resources/boost/skills/atrium-development/SKILL.md'), ['guardian.routes.enabled', 'atrium.integrations.guardian.screens', 'responseHandler(']],
]);

it('has Guardian in the pull request template\'s D-089 release items', function (): void {
    $template = (string) file_get_contents(docsPath('.github/pull_request_template.md'));

    preg_match('/^### [^\n]*D-089[^\n]*\n(.*?)(?=^#)/ms', $template, $section);

    expect($section[1] ?? '')->toContain('Guardian');
});

it('lists the screen route in the API table', function (): void {
    expect(docsSection(docsPath('README.md'), 'The API'))
        ->toContain('`atrium.screens.show`')
        ->toContain('`GET screens/{screen}`');
});

it('describes the integrations in the agent docs', function (string $path, array $phrases): void {
    expect((string) file_get_contents($path))->toContain(...$phrases)
        ->not->toContain('src/Integrations/{Pkg}')
        ->not->toContain('{Pkg}Feature');
})->with([
    'CLAUDE.md' => [docsPath('CLAUDE.md'), ['src/Domains/Integrations', 'integration.json', 'D-090', 'ui/sdk/schema/integration.schema.json', 'expectIntegrationManifest()', 'atrium/integrations', 'useAtriumIntegration(', 'D-089', 'MODULES.md']],
    'components standard' => [docsPath('docs/agent/standards/atrium/components.md'), ['D-089', 'MODULES.md', 'useAtriumIntegration(', '[[integrations]]']],
    'domains standard' => [docsPath('docs/agent/standards/atrium/domains.md'), ['`Integrations`', 'D-090', 'atrium.screens.show']],
    'Boost skill' => [docsPath('resources/boost/skills/atrium-development/SKILL.md'), ['atrium.integrations.{pkg}.enabled', 'integration.json', 'Atrium::integration(', 'polycart.atrium', 'polycart.routes.enabled', 'roster.routes.enabled', 'Pennant', 'useAtriumIntegration(']],
]);

it('has the local integrations standard', function (): void {
    $standard = (string) file_get_contents(docsPath('docs/agent/standards/atrium/integrations.md'));

    expect($standard)
        ->toStartWith("---\n")
        ->toContain('description:')
        ->toContain('kind: architectural')
        // Layout.
        ->toContain('src/Domains/Integrations')
        ->toContain('atrium/src/integration.json')
        ->toContain('D-090')
        ->toContain('ui/sdk/schema/integration.schema.json')
        ->toContain('cases.json')
        ->toContain('atrium/')
        ->toContain('D-089')
        ->toContain('src/routes.ts')
        ->toContain('src/atrium.ts')
        // Data-only PHP, Vue through clients.
        ->toContain('static')
        ->toContain('RefactorCircus\\Cortex')
        ->toContain('useAtriumIntegration(')
        // Gating and hooks.
        ->toContain('InstalledPackages')
        ->toContain('Pennant')
        ->toContain('IntegrationHooks')
        ->toContain('$config')
        // No vendored clients (D-089 supersedes D-020).
        ->not->toContain('sync:clients')
        ->toContain('D-020')
        ->toContain('D-032');
});

it('lists the integrations standard in the standards index', function (): void {
    // The index is generated by ringside and git-ignored; a fresh checkout
    // has none until `vendor/bin/ringside sync` (or `composer install`) runs.
    if (! is_file(docsPath('docs/agent/standards.index.yml'))) {
        $this->markTestSkipped('No standards index: run vendor/bin/ringside sync.');
    }

    expect((string) file_get_contents(docsPath('docs/agent/standards.index.yml')))
        ->toContain('atrium/integrations:')
        ->toContain('path: docs/agent/standards/atrium/integrations.md');
});

it('has the integration release items in the pull request template', function (): void {
    $template = (string) file_get_contents(docsPath('.github/pull_request_template.md'));

    expect($template)
        // D-089: each package ships its own module, pinned to the SDK's tag.
        ->toContain('MODULES.md')
        ->toContain('D-089')
        ->toContain('github:refactor-circus/atrium#v2.0.0&path:ui/sdk')
        ->not->toContain('ui/modules')
        // D-037: the Keystone constraint.
        ->toContain('refactor-circus/keystone')
        ->toContain('D-037');

    // Every release item names its owner.
    $releaseChecks = (string) strstr($template, '## Release checks');

    preg_match_all('/^- \[ \] .*$(?:\n(?!- \[ \]|#).*)*/m', $releaseChecks, $items);

    expect($items[0])->not->toBeEmpty();

    foreach ($items[0] as $item) {
        expect($item)->toContain('Owner:');
    }
});

/*
 * Atrium 3.0 (AC 14 to 16): the CHANGELOG's v3.0.0 entry, UPGRADE.md's guide
 * from 2.x, and the README and the Boost skill on Keystone and Keen, the
 * history permission, Keen's history route and tool, and the Cortex switch.
 */

it('has the v3.0.0 entry in the CHANGELOG (AC 14)', function (): void {
    $unreleased = docsSection(docsPath('CHANGELOG.md'), '[v3.0.0](https://github.com/Refactor-Circus/Atrium/compare/v2.1.0...v3.0.0) - 2026-12-09');

    expect(ltrim($unreleased))->toStartWith('Released as v3.0.0')
        ->and($unreleased)
        ->toContain('### Breaking')
        ->toContain('### Added')
        ->toContain('### Changed')
        ->toContain('`refactor-circus/keystone` `^3.0`')
        ->toContain('`refactor-circus/keen` `^3.0`')
        ->toContain('`atrium.audit.view`')
        ->toContain("`['api', 'auth:api']`")
        ->toContain('`ATRIUM_CORTEX_ENABLED`')
        ->toContain('`list-atrium-history-tool`')
        ->toContain('`atrium.cortex.enabled`')
        ->toContain('UPGRADE.md');
});

it('has the upgrade guide to 3.2, copying migrations a host already ran', function (): void {
    expect(docsSection(docsPath('UPGRADE.md'), 'Upgrading to 3.2 from 3.1'))->not->toBe('')
        ->toContain('cp vendor/refactor-circus/atrium/database/migrations/*.php database/migrations/')
        ->toContain('do not publish them')
        ->toContain('php artisan vendor:publish --tag="atrium-migrations"')
        ->and(docsSection(docsPath('CHANGELOG.md'), '[v3.2.0](https://github.com/Refactor-Circus/Atrium/compare/v3.1.1...v3.2.0) - 2026-12-18'))
        ->toContain('cp vendor/refactor-circus/atrium/database/migrations/*.php database/migrations/')
        ->toContain('Atrium only publishes its migrations');
});

it('has the upgrade guide to 3.0 (AC 15)', function (): void {
    expect(docsSection(docsPath('UPGRADE.md'), 'Upgrading to 3.0 from 2.x'))->not->toBe('')
        ->toContain('atrium.audit.view')
        ->toContain('list-atrium-history-tool')
        ->toContain('ATRIUM_CORTEX_ENABLED')
        // Require Atrium 3, which brings Keystone 3 and Keen 3, and migrate.
        ->toContain('composer require refactor-circus/atrium:^3.0')
        ->toContain('php artisan migrate')
        // Grant the history permission.
        ->toContain('php artisan guardian:sync-permissions')
        // Keen serves the history.
        ->toContain('GET atrium/api/history')
        ->toContain('`keen.history`')
        ->toContain('`atrium.audit.enabled`')
        ->toContain('Authorize::class')
        // The middleware list, and modules need no rebuild.
        ->toContain('`atrium.routes.middleware`')
        ->toContain('list of strings')
        ->toContain('`ATRIUM_SHARED_API`')
        ->toContain('no rebuild');
});

it('names Keystone and Keen as the suite packages Atrium requires (AC 16)', function (string $path): void {
    expect((string) file_get_contents($path))
        ->not->toContain('requires only Keystone')
        ->not->toContain('requires only [Keystone]')
        ->not->toContain('still requires only')
        ->toContain('refactor-circus/keen')
        ->toContain('UPGRADE.md');
})->with([
    'README' => docsPath('README.md'),
    'Boost skill' => docsPath('resources/boost/skills/atrium-development/SKILL.md'),
]);

it('documents the history permission, Keen\'s route and tool, and the Cortex switch in the README (AC 16)', function (): void {
    expect(docsSection(docsPath('README.md'), 'MCP server'))
        ->toContain('`list-atrium-history-tool`')
        ->toContain('`atrium.cortex.enabled`')
        ->toContain('ATRIUM_CORTEX_ENABLED')
        ->toContain('`atrium-dashboards-shares-destroy`')
        ->toContain('Parity::owns()')
        ->and(docsSection(docsPath('README.md'), 'The API'))
        ->toContain('`GET history`')
        ->toContain('`list-atrium-history-tool`')
        ->toContain('`atrium.audit.view`')
        ->toContain('`atrium.audit.enabled`')
        ->and(docsSection(docsPath('README.md'), 'Permissions'))
        ->toContain('| `atrium.audit.view` |')
        ->toContain('`view`')
        ->toContain('`viewAny`')
        ->toContain('`atrium.authorization.enabled`')
        ->and(docsSection(docsPath('README.md'), 'Configuration'))
        ->toContain('| `cortex.enabled` |')
        ->toContain('list of strings');
});

it('teaches the history permission, Keen\'s route and tool, and the Cortex switch in the Boost skill (AC 16)', function (): void {
    expect((string) file_get_contents(docsPath('resources/boost/skills/atrium-development/SKILL.md')))
        ->toContain('atrium.audit.view')
        ->toContain('list-atrium-history-tool')
        ->toContain('GET {atrium.routes.prefix}/history')
        ->toContain('atrium.cortex.enabled')
        ->toContain('ATRIUM_CORTEX_ENABLED')
        ->toContain('Keen::authorizeHistory(');
});

it('has the release checks in the pull request template', function (): void {
    expect((string) file_get_contents(docsPath('.github/pull_request_template.md')))
        // The placement uuid migration on the databases CI does not run.
        ->toContain('MySQL')
        ->toContain('Postgres')
        // Sibling packages stay on a tag range until they move to ^2.
        ->toContain('^1')
        ->toContain('dev-main')
        ->toContain('Cortex, Impex, Keen, PennantPlus, Polycart, Roster and Showroom')
        // The release tags giget and Composer resolve.
        ->toContain('v*')
        // The manual doc items, each with its owner.
        ->toContain('Owner: PR author')
        ->toContain('README')
        ->toContain('Boost skill')
        ->toContain('CLAUDE.md')
        ->toContain('atrium/components')
        ->toContain('atrium/domains');
});

it('has the Keen 4 upgrade guide, with the opt-in flags', function (): void {
    expect(docsSection(docsPath('UPGRADE.md'), 'Upgrading to Keen 4'))->not->toBe('')
        ->toContain('`refactor-circus/keen` `^4.0`')
        ->toContain('`atrium.keen.history.routes`')
        ->toContain('`atrium.keen.history.mcp`')
        ->toContain('ATRIUM_KEEN_HISTORY_ROUTES')
        ->toContain('ATRIUM_KEEN_HISTORY_MCP')
        ->toContain('route:cache')
        ->and(docsSection(docsPath('CHANGELOG.md'), '[v4.0.0](https://github.com/Refactor-Circus/Atrium/compare/v3.2.0...v4.0.0) - 2026-12-21'))
        ->toContain('Keen `^4.0`')
        ->toContain('`atrium.keen.history.routes`');
});

it('documents the Keen history flags in the README and the Boost skill', function (): void {
    expect(docsSection(docsPath('README.md'), 'Configuration'))
        ->toContain('| `keen.history.routes` |')
        ->toContain('| `keen.history.mcp` |')
        ->and((string) file_get_contents(docsPath('resources/boost/skills/atrium-development/SKILL.md')))
        ->toContain("Keen::historyRoutes('atrium')")
        ->toContain("Keen::historyTools('atrium')")
        ->toContain('atrium.keen.history.mcp');
});
