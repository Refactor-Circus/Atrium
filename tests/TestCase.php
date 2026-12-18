<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\Concerns\WithLaravelMigrations;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Atrium\AtriumServiceProvider;
use RefactorCircus\Atrium\Domains\Frontend\Services\ModuleDiscovery;
use RefactorCircus\Atrium\Testing\ResetsScreenExtensions;
use RefactorCircus\Keen\KeenServiceProvider;
use ReflectionClass;
use RuntimeException;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use ResetsScreenExtensions;
    use WithLaravelMigrations;

    /**
     * A vendor directory whose Composer install has no packages.
     */
    private const string EMPTY_VENDOR = __DIR__.'/Fixtures/Vendor';

    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Atrium, with Passport, laravel/mcp and Keen, which a host gets through
     * package discovery once Atrium is required (D-002, D-008; v3 D-002,
     * D-003). Keen serves Atrium's history and records its changes; its
     * migrations run with the test database (defineDatabaseMigrations()).
     * Tests that count queries or writes turn `atrium.audit.enabled` off.
     */
    protected function getPackageProviders($app): array
    {
        return [
            PassportServiceProvider::class,
            McpServiceProvider::class,
            AtriumServiceProvider::class,
            KeenServiceProvider::class,
        ];
    }

    /**
     * Sign the user in as a host's browser is: to the session the page is
     * served in and, through the Passport cookie the page sets, to the API's
     * `api` guard (`auth:api`, D-015). A named guard signs in to that guard
     * alone (PlugAndPlayTest signs in to `web` and follows the cookie).
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    /**
     * Pretend the app is running in a non-local environment for the duration
     * of a test, without letting the database teardown prompt for
     * confirmation the way a real production run would.
     */
    protected function withEnvironment(string $environment): void
    {
        $this->app->detectEnvironment(fn (): string => $environment);

        $this->app->make(ConsoleKernel::class);
        $this->app->instance('env', $environment);

        $this->beforeApplicationDestroyed(function (): void {
            $this->app->detectEnvironment(fn (): string => 'testing');
            $this->app->instance('env', 'testing');
        });
    }

    /**
     * The session's CSRF check stays out of the way of the page's tests, as
     * it does for any Laravel suite, and of a test that moves the API into
     * the `web` group. HTTP calls nothing fakes are refused.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);

        // No test reaches the network: a request no fake answers fails.
        Http::preventStrayRequests();
    }

    protected function defineEnvironment($app): void
    {
        if (method_exists($this, 'usePublishScratchPaths')) {
            $this->usePublishScratchPaths($app);
        }

        // Atrium discovers front-end modules and integration manifests in an
        // install with no package that declares one, though the real one has
        // Keen (v3 D-002): a test reports the packages it needs installed with
        // IntegrationFixture::installed() or adds them with Atrium::module().
        // Composer's `package:discover` caches the real install's modules
        // (Keen's) in the skeleton's bootstrap cache; that cache describes
        // another vendor directory, so each test starts without it.
        (new Filesystem)->delete($app->bootstrapPath('cache/atrium-modules.php'));

        $app->extend(ModuleDiscovery::class, fn (ModuleDiscovery $discovery, Application $app): ModuleDiscovery => new ModuleDiscovery(
            $app->make(Filesystem::class),
            self::EMPTY_VENDOR,
            $app->bootstrapPath('cache/atrium-modules.php'),
        ));

        tap($app->make(Repository::class), function (Repository $config): void {
            $config->set('app.key', 'base64:'.base64_encode(random_bytes(32)));

            // The suite (and the contract fixtures) serve the SPA at the root,
            // so integration links read as the paths the modules route to;
            // tests of the default `/atrium` set it back.
            $config->set('atrium.client_path', '/');

            // Passport's install (D-008): the API's `auth:api` guard on the
            // `passport` driver, and the keys `passport:keys` would write.
            $keys = self::passportKeys();

            $config->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
            $config->set('passport.private_key', $keys['private']);
            $config->set('passport.public_key', $keys['public']);

            $config->set('database.default', 'testing');
            $config->set('database.connections.testing', [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                // Cascade deletes only apply when SQLite enforces them.
                'foreign_key_constraints' => true,
            ]);
        });
    }

    /**
     * Neither Atrium nor Keen loads its migrations (a host publishes them),
     * so the suite runs both packages' migrations itself, Keen's from
     * wherever Composer installed it.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
        $this->loadMigrationsFrom(dirname((string) (new ReflectionClass(KeenServiceProvider::class))->getFileName(), 2).'/database/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
