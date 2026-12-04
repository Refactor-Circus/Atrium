<?php

namespace Workbench\App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider;
use RefactorCircus\Atrium\Facades\Atrium;
use RuntimeException;
use Workbench\App\Atrium\DemoData;
use Workbench\App\Atrium\DemoPlugin;
use Workbench\App\Atrium\DemoScreens;
use Workbench\App\Atrium\DemoSuite;
use Workbench\App\Models\User;
use Workbench\App\OpenApi\AtriumOpenApi;
use Workbench\App\OpenApi\ExportOpenApiCommand;

/**
 * The workbench app is a host application of Atrium: `composer serve` serves
 * it on :8000, Atrium's page at /atrium (signed in as testbench.yaml's
 * `workbench.user` through /_workbench), with every staged suite module and
 * the workbench's own demo module loaded into it.
 *
 * It also holds the one Scramble configuration `workbench:openapi` exports
 * openapi.json with (`composer openapi:export`, AtriumOpenApi). Nothing in
 * src/ knows about Scramble: it is a dev dependency.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // The host's auth is Atrium's default: the session for the page
        // (web + auth, then Authorize), and Passport's `api` guard for the
        // API (api + auth:api, then Authorize), which the front end signs in
        // to with the cookie the page sets (D-008, D-015).
        $this->app->register(PassportServiceProvider::class);

        config([
            ...AtriumOpenApi::config(),
            'auth.guards.api' => ['driver' => 'passport', 'provider' => 'users'],
            'auth.providers.users.model' => User::class,
        ]);

        // The served workbench stands in for every suite package (DemoSuite),
        // with the packages' own modules when ATRIUM_SUITE_PATH points at their checkouts.
        if (DemoSuite::enabled($this->app)) {
            DemoSuite::register($this->app);
        }
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        self::ensurePassportKeys();

        if ($this->app->runningInConsole()) {
            $this->commands([ExportOpenApiCommand::class]);
        }

        AtriumOpenApi::register();

        // Installed packages are discovered from their composer.json; the
        // workbench app is the host, so it registers its plugin explicitly.
        Atrium::plugin(DemoPlugin::class);

        DemoScreens::register(Atrium::screens());

        // The workbench's own front-end module (ui/workbench), loaded the way
        // an app loads one it builds itself.
        Atrium::module(self::ui('workbench'));

        if (DemoSuite::enabled($this->app)) {
            DemoSuite::boot();
        }

        // The workbench dashboard is open to anyone signed in.
        // A real application defines a real gate.
        Gate::define('atrium.view', fn ($user = null): bool => true);

        // The permissions the demo's navigation is gated by. The seeded admin
        // holds all of them; everyone signed in may read reports.
        Gate::define('viewReports', fn (User $user): bool => true);
        Gate::define('administer', fn (User $user): bool => $user->email === 'admin@example.com');
        Gate::define('manageBilling', fn (User $user): bool => $user->email === 'admin@example.com');

        // A stand-in for a feature-flag package: `audit-log` is off, so its
        // navigation item stays hidden.
        Atrium::resolveFeaturesUsing(fn (string $feature): bool => DemoData::FEATURES[$feature] ?? true);
    }

    /**
     * Passport's keys, as `passport:keys` writes them, made on the first boot
     * of a fresh workbench: the `api` guard cannot be built without them.
     */
    private static function ensurePassportKeys(): void
    {
        $private = Passport::keyPath('oauth-private.key');
        $public = Passport::keyPath('oauth-public.key');

        if (file_exists($private) && file_exists($public)) {
            return;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $pem) || ! is_string($pem)) {
            throw new RuntimeException('The workbench could not make Passport\'s keys: '.openssl_error_string());
        }

        file_put_contents($private, $pem);
        file_put_contents($public, $details['key']);
        chmod($private, 0600);
        chmod($public, 0600);
    }

    /**
     * A folder of the package's `ui/` workspace.
     */
    public static function ui(string $path): string
    {
        return dirname(__DIR__, 3).'/ui/'.$path;
    }
}
