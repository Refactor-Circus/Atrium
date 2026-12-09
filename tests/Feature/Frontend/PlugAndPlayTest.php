<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Frontend;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use RefactorCircus\Atrium\Tests\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Workbench\App\Models\User;

/**
 * Plug and play (AC 5): a host that ran `composer require` and Passport's
 * own install, and nothing else (no Node, no publish step, no public
 * symlink, no Atrium config), serves the page at the default client path,
 * every file it references, and an API its front end signs in to with the
 * Passport cookie the page set.
 *
 * TestCase stands in for Passport's install: its keys and the `api` guard
 * on the `passport` driver. The host's user model uses HasApiTokens.
 */
final class PlugAndPlayTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $config = $app->make(Repository::class);

        // Atrium's own defaults: the suite serves the page at the root.
        $config->set('atrium.client_path', '/atrium');

        // The host's user model, with Passport's HasApiTokens.
        $config->set('auth.providers.users.model', User::class);
    }

    private function user(): User
    {
        return User::query()->where('email', 'ann@example.com')->first()
            ?? User::forceCreate(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => bcrypt('x')]);
    }

    /**
     * The page, for a user signed in to the host's session alone (the `web`
     * guard), as a browser that signed in to the host gets it.
     *
     * @return TestResponse<Response>
     */
    private function page(string $path = '/atrium'): TestResponse
    {
        // A signed-in user passes the gate in `local` with no gate defined
        // (D-086): the host defines nothing.
        $this->withEnvironment('local');

        return $this->actingAs($this->user(), 'web')->get($path)->assertOk();
    }

    /**
     * @return array{csrf: string, token: string}
     */
    private function signIn(): array
    {
        $response = $this->page();

        preg_match('#id="atrium-boot"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $matches);

        /** @var array{csrf_token: string} $boot */
        $boot = json_decode($matches[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $cookie = $response->getCookie(Passport::cookie());

        $this->assertNotNull($cookie);

        return ['csrf' => $boot['csrf_token'], 'token' => (string) $cookie->getValue()];
    }

    public function test_the_host_configures_nothing_of_atriums(): void
    {
        /** @var array<string, mixed> $shipped */
        $shipped = require dirname(__DIR__, 3).'/config/atrium.php';

        $this->assertSame($shipped['routes'], config('atrium.routes'));
        $this->assertSame($shipped['client'], config('atrium.client'));
        $this->assertSame($shipped['assets'], config('atrium.assets'));
        $this->assertSame('/atrium', config('atrium.client_path'));
        $this->assertSame(['driver' => 'passport', 'provider' => 'users'], config('auth.guards.api'));
    }

    public function test_it_serves_the_page_at_the_default_client_path_and_any_deep_link_under_it(): void
    {
        foreach (['/atrium', '/atrium/', '/atrium/impex/runs/42', '/atrium/settings/general?tab=x'] as $path) {
            $this->page($path)
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('<div id="__nuxt"></div>', false);

            $this->assertSame('atrium.app', Route::getRoutes()->match(Request::create($path))->getName(), $path);
        }
    }

    public function test_every_file_the_page_references_answers_200_from_the_asset_route_with_no_public_symlink(): void
    {
        $this->assertFileDoesNotExist(public_path('vendor/atrium'));

        $html = (string) $this->page()->getContent();

        preg_match_all('#<(?:script|link)\b[^>]*\b(?:src|href)="([^"]+)"#', $html, $references);
        preg_match('#<script type="importmap"[^>]*>(.*?)</script>#s', $html, $importMap);

        /** @var array{imports: array<string, string>} $map */
        $map = json_decode($importMap[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $urls = array_values(array_unique([...$references[1], ...array_values($map['imports'])]));

        $this->assertNotEmpty($references[1]);
        $this->assertCount(8, $map['imports']);

        foreach ($urls as $url) {
            $this->assertSame('atrium.assets', Route::getRoutes()->match(Request::create($url))->getName(), $url);
            $this->get($url)->assertOk();
        }
    }

    public function test_every_file_of_the_build_answers_200_where_nuxt_loads_it_from(): void
    {
        $html = (string) $this->page()->getContent();

        preg_match('#window\.__NUXT__ = (\{.*?\});</script>#s', $html, $matches);

        /** @var array{config: array{app: array{cdnURL: string, buildAssetsDir: string}}} $nuxt */
        $nuxt = json_decode($matches[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $base = rtrim($nuxt['config']['app']['cdnURL'], '/').'/'.trim($nuxt['config']['app']['buildAssetsDir'], '/').'/';
        $files = glob(dirname(__DIR__, 3).'/dist/_nuxt/*') ?: [];

        // Nuxt's lazy chunks, fonts and page styles: every one through the asset route.
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->get($base.basename($file))->assertOk();
        }
    }

    public function test_the_front_end_calls_the_api_with_the_passport_cookie_the_page_set(): void
    {
        ['csrf' => $csrf, 'token' => $token] = $this->signIn();

        $this->withCredentials()
            ->withCookie(Passport::cookie(), $token)
            ->withHeader('X-CSRF-TOKEN', $csrf)
            ->getJson(route('atrium.shell'))
            ->assertOk()
            ->assertJsonPath('data.user.email', 'ann@example.com');
    }

    public function test_the_api_refuses_the_cookie_without_the_pages_csrf_token(): void
    {
        ['token' => $token] = $this->signIn();

        $this->withCredentials()
            ->withCookie(Passport::cookie(), $token)
            ->withHeader('X-CSRF-TOKEN', 'not-the-token')
            ->getJson(route('atrium.shell'))
            ->assertUnauthorized();
    }

    public function test_the_api_refuses_a_session_without_the_passport_cookie(): void
    {
        $this->signIn();

        $this->getJson(route('atrium.shell'))->assertUnauthorized();
    }
}
