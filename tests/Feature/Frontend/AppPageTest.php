<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Laravel\Passport\Http\Middleware\CreateFreshApiToken;
use Laravel\Passport\Passport;
use RefactorCircus\Atrium\Facades\Atrium;
use Workbench\App\Models\User;

/*
 * The one Blade page under Nuxt (AC 4): the order it writes the page in,
 * Nuxt's runtime config pointing the client at `client_path` and the asset
 * route, the CSP nonce on every script, and Passport's API cookie.
 */

function appPageUser(): User
{
    return User::query()->where('email', 'ann@example.com')->first()
        ?? User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
}

/**
 * Atrium's own `dist/build.json`.
 *
 * @return array{hash: string, entry: array{script: string, styles: list<string>}, imports: array<string, string>}
 */
function appPageBuild(): array
{
    /** @var array{hash: string, entry: array{script: string, styles: list<string>}, imports: array<string, string>} */
    return json_decode((string) file_get_contents(dirname(__DIR__, 3).'/dist/build.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The page's `window.__NUXT__`, decoded.
 *
 * @return array{config: array{public: array<string, mixed>, app: array{baseURL: string, buildAssetsDir: string, cdnURL: string}}}
 */
function nuxtConfig(string $html): array
{
    preg_match('#window\.__NUXT__ = (\{.*?\});</script>#s', $html, $matches);

    /** @var array{config: array{public: array<string, mixed>, app: array{baseURL: string, buildAssetsDir: string, cdnURL: string}}} */
    return json_decode($matches[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The URL Nuxt loads a file of its build from: `cdnURL`, then
 * `buildAssetsDir`, then the file's name (Nuxt's `buildAssetsURL()`).
 *
 * @param  array{cdnURL: string, buildAssetsDir: string}  $app
 */
function nuxtAssetUrl(array $app, string $file): string
{
    return rtrim($app['cdnURL'], '/').'/'.trim($app['buildAssetsDir'], '/').'/'.basename($file);
}

beforeEach(function (): void {
    Gate::define('viewAtrium', fn (): bool => true);
    Route::get('login', fn () => 'login')->name('login');
});

it('writes the page in order: colour mode and the module queue, Nuxt\'s config, the import map and stylesheets, the boot JSON, the module scripts, Nuxt\'s entry last', function (): void {
    Atrium::module(__DIR__.'/../../Fixtures/Frontend/billing');

    $html = (string) $this->actingAs(appPageUser())->get('/')->assertOk()->getContent();
    $build = appPageBuild();
    $base = url('vendor/atrium/atrium/'.substr($build['hash'], 0, 12));
    $entry = '<script type="module" src="'.$base.'/'.$build['entry']['script'].'"';
    $module = '<script type="module" src="'.url('vendor/atrium/billing/abcdef012345/dist/atrium/atrium.js').'"';

    $positions = [
        'colour mode' => strpos($html, "localStorage.getItem('vueuse-color-scheme')"),
        'module queue' => strpos($html, 'window.Atrium = window.Atrium ||'),
        'nuxt config' => strpos($html, 'window.__NUXT__ = '),
        'import map' => strpos($html, '<script type="importmap"'),
        'stylesheets' => strpos($html, '<link rel="stylesheet" href="'.$base.'/'.$build['entry']['styles'][0].'">'),
        'boot JSON' => strpos($html, 'id="atrium-boot"'),
        'mount point' => strpos($html, '<div id="__nuxt"></div>'),
        'module script' => strpos($html, $module),
        'nuxt entry' => strpos($html, $entry),
    ];

    expect($positions)->each->toBeInt();

    $order = $positions;
    asort($order);

    expect(array_keys($order))->toBe(array_keys($positions))
        // Nothing runs after Nuxt's entry.
        ->and(strrpos($html, '<script'))->toBe($positions['nuxt entry'])
        ->and($html)->not->toContain('<div id="atrium">');
});

it('sets Nuxt\'s baseURL to the client path, and its assets to the asset route', function (string $clientPath, string $baseUrl): void {
    config(['atrium.client_path' => $clientPath]);

    $html = (string) $this->actingAs(appPageUser())->get(rtrim($clientPath, '/').'/dashboards/x')->assertOk()->getContent();
    $nuxt = nuxtConfig($html);
    $build = appPageBuild();

    expect($nuxt['config']['app']['baseURL'])->toBe($baseUrl)
        ->and($nuxt['config']['public'])->toBe([])
        ->and($html)->toContain('"public":{}');

    foreach ([$build['entry']['script'], ...$build['entry']['styles'], ...array_values($build['imports'])] as $file) {
        $url = nuxtAssetUrl($nuxt['config']['app'], $file);

        // The very URL the page itself loads the file from, on the asset route.
        expect($url)->toBe(url('vendor/atrium/atrium/'.substr($build['hash'], 0, 12).'/'.$file))
            ->and(Route::getRoutes()->match(Request::create($url))->getName())->toBe('atrium.assets');

        $this->get($url)->assertOk();
    }
})->with([
    'the root' => ['/', '/'],
    'a path' => ['/admin/console', '/admin/console/'],
]);

it('puts the CSP nonce on every script', function (): void {
    Atrium::module(__DIR__.'/../../Fixtures/Frontend/billing');
    Vite::useCspNonce('n0nce-for-atrium');

    $html = (string) $this->actingAs(appPageUser())->get('/')->assertOk()->getContent();

    preg_match_all('#<script\b[^>]*>#', $html, $scripts);

    expect($scripts[0])->toHaveCount(6)
        ->each->toContain('nonce="n0nce-for-atrium"');
});

it('runs Passport\'s CreateFreshApiToken on the page, after its own middleware', function (): void {
    $route = Route::getRoutes()->getByName('atrium.app');

    expect($route)->not->toBeNull()
        ->and($route?->gatherMiddleware())->toBe([...config('atrium.client.middleware'), CreateFreshApiToken::class]);

    $response = $this->actingAs(appPageUser())->get('/')->assertOk();

    expect($response->getCookie(Passport::cookie()))->not->toBeNull();
});

it('gives a page the gate refuses no API cookie', function (): void {
    Gate::define('viewAtrium', fn (): bool => false);

    $response = $this->actingAs(appPageUser())->get('/')->assertForbidden();

    expect($response->getCookie(Passport::cookie(), decrypt: false))->toBeNull();
});

it('renders the one view Atrium has', function (): void {
    $this->actingAs(appPageUser())->get('/')->assertOk()->assertViewIs('atrium::app');

    $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/resources/views', FilesystemIterator::SKIP_DOTS));
    $files = [];

    foreach ($views as $file) {
        $files[] = $file->getFilename();
    }

    expect($files)->toBe(['app.blade.php']);
});
