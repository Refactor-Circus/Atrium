<?php

declare(strict_types=1);

use RefactorCircus\Atrium\Atrium;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Dashboard\Support\UserAudienceResolver;
use RefactorCircus\Atrium\Support\ClientPath;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Testing\ConfigShape;

function configFilePath(): string
{
    return dirname(__DIR__, 2).'/config/atrium.php';
}

/**
 * The banner comment above the `routes` key.
 */
function routesBanner(): string
{
    $contents = (string) file_get_contents(configFilePath());

    $start = strpos($contents, '| API Routes');
    $end = strpos($contents, "'routes' =>");

    expect($start)->toBeInt()->and($end)->toBeInt()->toBeGreaterThan($start);

    return substr($contents, (int) $start, (int) $end - (int) $start);
}

/**
 * The banner comment above the `client_path` key (the page, D-079).
 */
function pageBanner(): string
{
    $contents = (string) file_get_contents(configFilePath());

    $start = strpos($contents, '| The Page');
    $end = strpos($contents, "'client_path' =>");

    expect($start)->toBeInt()->and($end)->toBeInt()->toBeGreaterThan($start);

    return substr($contents, (int) $start, (int) $end - (int) $start);
}

/**
 * The banner comment above the `gate` key.
 */
function gateBanner(): string
{
    $contents = (string) file_get_contents(configFilePath());

    $start = strpos($contents, '| Authorization Gate');
    $end = strpos($contents, "'gate' =>");

    expect($start)->toBeInt()->and($end)->toBeInt()->toBeGreaterThan($start);

    return substr($contents, (int) $start, (int) $end - (int) $start);
}

/**
 * The banner comment titled `$heading`, up to the `$key` it documents.
 */
function configBanner(string $heading, string $key): string
{
    $contents = (string) file_get_contents(configFilePath());

    $start = strpos($contents, '| '.$heading."\n");
    $end = strpos($contents, "'{$key}' =>");

    expect($start)->toBeInt()->and($end)->toBeInt()->toBeGreaterThan($start);

    return substr($contents, (int) $start, (int) $end - (int) $start);
}

/**
 * The config file read while the environment holds `$env`, which is
 * removed again afterwards.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function configWithEnv(array $env): array
{
    foreach ($env as $name => $value) {
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    try {
        /** @var array<string, mixed> $config */
        $config = require configFilePath();

        return $config;
    } finally {
        foreach (array_keys($env) as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }
}

it('defaults the API routes to the atrium/api prefix, the api group, the Passport guard and Authorize last', function (): void {
    /** @var array<string, mixed> $config */
    $config = require configFilePath();

    // D-015: the `api` group binds `{dashboard:uuid}`, Passport's guard signs
    // the user in, and Authorize (the viewAtrium gate) runs last.
    expect($config['routes'])->toBe([
        'enabled' => true,
        'prefix' => 'atrium/api',
        'middleware' => ['api', 'auth:api', Authorize::class],
    ])->and(config('atrium.routes.middleware'))->toBe(['api', 'auth:api', Authorize::class])
        ->and($config['client_path'])->toBe('/atrium')
        ->and($config['client'])->toBe(['enabled' => true, 'middleware' => ['web', 'auth', Authorize::class]])
        ->and($config['assets'])->toBe(['path' => 'vendor/atrium'])
        ->and($config['scripts'])->toBe([])
        ->and($config['styles'])->toBe([])
        ->and($config['icons'])->toBe(['remote' => false]);
});

it('documents the prefix, the middleware and that Authorize stays last', function (): void {
    expect(routesBanner())
        ->toContain('`atrium/api`')
        ->toContain("['api', 'auth:api', Authorize::class]")
        ->toContain('Keep')
        ->toContain('Authorize::class last');
});

it('says the API signs in through Passport, with the page\'s cookie, and names another guard to swap in', function (): void {
    expect(routesBanner())
        ->toContain('Laravel Passport')
        ->toContain('passport:install')
        ->toContain('`passport` driver')
        ->toContain('CreateFreshApiToken')
        ->toContain('`auth:sanctum`')
        ->toContain('`auth:api`')
        ->not->toContain('Atrium ships no authentication');
});

it('documents that the page sets the Passport cookie the front end calls the API with', function (): void {
    expect(pageBanner())->toContain('CreateFreshApiToken');
});

it('documents client_path, the page, its assets and the app\'s scripts', function (): void {
    expect(pageBanner())
        ->toContain('Default: `/atrium`.')
        ->toContain('client.middleware')
        ->toContain('assets.path')
        ->toContain('No')
        ->toContain('publish step')
        ->toContain('Atrium::script()')
        ->toContain('icons.remote');
});

it('documents the CORS, CSRF and token setup a cross-origin SPA needs', function (): void {
    expect(routesBanner())
        ->toContain('CORS `paths`')
        ->toContain('`supports_credentials`')
        ->toContain('CSRF')
        ->toContain('Sanctum SPA flow')
        ->toContain('`Authorization` header');
});

it('warns that the viewAtrium gate lets users through in local, and names AtriumUser', function (): void {
    expect(gateBanner())
        ->toContain('AtriumUser')
        ->toContain('`atrium.view`')
        ->toContain('`viewAtrium` gate')
        ->toContain('`local` environment')
        ->toContain('APP_ENV=local');
});

it('no longer ships the v1 config keys, and keeps theme', function (): void {
    /** @var array<string, mixed> $config */
    $config = require configFilePath();

    expect($config)->not->toHaveKeys(['path', 'domain', 'middleware', 'alpine', 'logout_route'])
        ->and($config)->toHaveKey('theme')
        ->and(config('atrium'))->not->toHaveKeys(['path', 'domain', 'middleware', 'alpine', 'logout_route']);
});

it('builds client links from app.url and atrium.client_path', function (): void {
    config(['app.url' => 'https://app.test', 'atrium.client_path' => '/admin']);

    expect(ClientPath::for('https://app.test/admin/orders?x=1'))->toBe(['path' => '/orders?x=1', 'external' => false])
        ->and(ClientPath::for('https://app.test/billing'))->toBe(['path' => 'https://app.test/billing', 'external' => true])
        ->and(ClientPath::for('https://docs.example/guide'))->toBe(['path' => 'https://docs.example/guide', 'external' => true])
        ->and(ClientPath::for('javascript:alert(1)'))->toBeNull();
});

it('treats a missing client_path as the root', function (): void {
    config(['app.url' => 'https://app.test', 'atrium.client_path' => null]);

    expect(ClientPath::for('https://app.test/orders'))->toBe(['path' => '/orders', 'external' => false]);
});

it('reports API version 2.0', function (): void {
    expect(Atrium::API_VERSION)->toBe('2.0');
});

it('follows the suite\'s shared config pattern (D-020)', function (): void {
    // Loads the file under APP_ENV local and production: the local MCP
    // server is on only in the first.
    ConfigShape::assertFollowsSuitePattern('atrium', configFilePath());
});

it('ships the web MCP server on, at mcp/atrium, behind the api group, the Passport guard and Authorize', function (): void {
    /** @var array{web: array<string, mixed>, local: array<string, mixed>} $mcp */
    $mcp = configWithEnv([])['mcp'];

    expect($mcp['web'])->toBe([
        'enabled' => true,
        'route' => 'mcp/atrium',
        'middleware' => ['api', 'auth:api', Authorize::class],
    ])->and($mcp['local']['handle'])->toBe('atrium')
        ->and(config('atrium.mcp.web.enabled'))->toBeTrue()
        ->and(config('atrium.mcp.web.route'))->toBe('mcp/atrium');
});

it('reads each shared switch from its env variable as a boolean', function (string $variable, string $key, string $value, bool $enabled): void {
    expect(data_get(configWithEnv([$variable => $value]), $key))->toBe($enabled);
})->with([
    'routes off' => ['ATRIUM_ROUTES_ENABLED', 'routes.enabled', 'false', false],
    'web MCP off' => ['ATRIUM_MCP_WEB_ENABLED', 'mcp.web.enabled', 'off', false],
    'web MCP anything else' => ['ATRIUM_MCP_WEB_ENABLED', 'mcp.web.enabled', 'maybe', false],
    'local MCP on' => ['ATRIUM_MCP_LOCAL_ENABLED', 'mcp.local.enabled', 'true', true],
    'authorization off' => ['ATRIUM_AUTHORIZATION_ENABLED', 'authorization.enabled', '0', false],
    'authorization on' => ['ATRIUM_AUTHORIZATION_ENABLED', 'authorization.enabled', 'yes', true],
    'audit off' => ['ATRIUM_AUDIT_ENABLED', 'audit.enabled', 'no', false],
    'cortex off' => ['ATRIUM_CORTEX_ENABLED', 'cortex.enabled', 'false', false],
    'cortex anything else' => ['ATRIUM_CORTEX_ENABLED', 'cortex.enabled', 'maybe', false],
]);

it('offers Atrium\'s MCP server to Cortex by default, in a cortex section after audit (D-001)', function (): void {
    $config = configWithEnv([]);

    expect($config['cortex'])->toBe(['enabled' => true])
        ->and(config('atrium.cortex.enabled'))->toBeTrue()
        ->and(array_search('cortex', array_keys($config), true))->toBe(array_search('audit', array_keys($config), true) + 1);

    ConfigShape::assertFollowsSuitePattern('atrium', configFilePath());
});

it('documents the Cortex switch and the dashboard-writing tools agents can reach', function (): void {
    expect(configBanner('Cortex', 'cortex'))
        ->toContain('Cortex 3')
        ->toContain('ATRIUM_CORTEX_ENABLED')
        ->toContain('atrium-dashboards-store')
        ->toContain('-update')
        ->toContain('-destroy')
        ->toContain('-layout')
        ->toContain('-clone')
        ->toContain('atrium-dashboards-shares-store');
});

it('documents that Keen records and serves Atrium\'s history behind atrium.audit.view', function (): void {
    expect(configBanner('Auditing', 'audit'))
        ->toContain('Keen')
        ->toContain('records')
        ->toContain('GET {atrium.routes.prefix}/history')
        ->toContain('list-atrium-history-tool')
        ->toContain('`atrium.audit.view`')
        ->toContain('hides');
});

it('documents the MCP server, its switches, its route and its OAuth guard', function (): void {
    expect(configBanner('MCP Server', 'mcp'))
        ->toContain('ATRIUM_MCP_WEB_ENABLED')
        ->toContain('ATRIUM_MCP_LOCAL_ENABLED')
        ->toContain('php artisan mcp:start atrium')
        ->toContain('`mcp/atrium`')
        ->toContain("['api', 'auth:api', Authorize::class]")
        ->toContain('atrium.mcp')
        ->toContain('Mcp::oauthRoutes()')
        ->toContain('passport:install')
        ->toContain('authentication middleware')
        ->toContain('Authorize::class last');
});

it('documents the authorization switch as a security setting', function (): void {
    expect(configBanner('Authorization', 'authorization'))
        ->toContain('ATRIUM_AUTHORIZATION_ENABLED')
        ->toContain('every')
        ->toContain('signed-in caller passes')
        ->toContain('ownership and shares')
        ->toContain('security setting');
});

it('defaults the audiences to the user alone, through the user audience resolver', function (): void {
    expect(configWithEnv([])['audiences'])->toBe([
        'types' => ['user' => null],
        'resolver' => UserAudienceResolver::class,
    ])->and(config('atrium.audiences.resolver'))->toBe(UserAudienceResolver::class);
});

it('documents the audience types, the null user model and the resolver contract', function (): void {
    expect(configBanner('Share Audiences', 'audiences'))
        ->toContain('types')
        ->toContain('`user`')
        ->toContain('null')
        ->toContain('auth provider')
        ->toContain('ResolvesAudiences')
        ->toContain('UserAudienceResolver');
});

it('names the manage-global-dashboards ability', function (): void {
    expect(configWithEnv([])['abilities'])->toBe([
        'manage_global_dashboards' => 'atrium.dashboards.manage-global',
    ])->and(config('atrium.abilities.manage_global_dashboards'))->toBe('atrium.dashboards.manage-global');
});

it('documents that global dashboards are denied until the ability is defined', function (): void {
    expect(configBanner('Abilities', 'abilities'))
        ->toContain('manage_global_dashboards')
        ->toContain('`atrium.dashboards.manage-global`')
        ->toContain('`manageAtriumGlobalDashboards`')
        ->toContain('Gate::define()')
        ->toContain('denied');
});

it('stores dashboard shares in atrium_dashboard_shares by default', function (): void {
    expect(configWithEnv([])['tables'])->toHaveKey('dashboard_shares', 'atrium_dashboard_shares')
        ->and(Tables::DEFAULTS)->toHaveKey('dashboard_shares', 'atrium_dashboard_shares');

    config()->set('atrium.tables', ['dashboards' => 'crm_dashboards']);

    expect(Tables::name('dashboard_shares'))->toBe('atrium_dashboard_shares');
});

it('documents the Keen history opt-in flags', function (): void {
    expect(configBanner('Keen history', 'keen'))
        ->toContain('ATRIUM_KEEN_HISTORY_ROUTES')
        ->toContain('ATRIUM_KEEN_HISTORY_MCP')
        ->toContain('`true`')
        ->toContain('route:cache');
});
