<?php

declare(strict_types=1);

use RefactorCircus\Atrium\Atrium;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Dashboard\Support\UserAudienceResolver;
use RefactorCircus\Atrium\Support\ClientPath;
use RefactorCircus\Atrium\Support\Tables;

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

it('ships the MCP server off, at mcp/atrium, behind the Passport guard and Authorize', function (): void {
    expect(configWithEnv([])['mcp'])->toBe([
        'enabled' => false,
        'path' => 'mcp/atrium',
        'middleware' => ['auth:api', Authorize::class],
    ])->and(config('atrium.mcp.enabled'))->toBeFalse()
        ->and(config('atrium.mcp.path'))->toBe('mcp/atrium')
        ->and(config('atrium.mcp.middleware'))->toBe(['auth:api', Authorize::class]);
});

it('reads atrium.mcp.enabled from ATRIUM_MCP_ENABLED as a boolean', function (string $value, bool $enabled): void {
    /** @var array{enabled: mixed} $mcp */
    $mcp = configWithEnv(['ATRIUM_MCP_ENABLED' => $value])['mcp'];

    expect($mcp['enabled'])->toBe($enabled);
})->with([
    'true' => ['true', true],
    'on' => ['on', true],
    'yes' => ['yes', true],
    '1' => ['1', true],
    'false' => ['false', false],
    'off' => ['off', false],
    'no' => ['no', false],
    '0' => ['0', false],
    'anything else' => ['maybe', false],
]);

it('documents the MCP server, its opt-in flag, its route and its OAuth guard', function (): void {
    expect(configBanner('MCP Server', 'mcp'))
        ->toContain('ATRIUM_MCP_ENABLED')
        ->toContain('`mcp/atrium`')
        ->toContain("['auth:api', Authorize::class]")
        ->toContain('atrium.mcp')
        ->toContain('Mcp::oauthRoutes()')
        ->toContain('passport:install')
        ->toContain('Authorize::class last');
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
