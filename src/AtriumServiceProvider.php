<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Console\Commands\InstallCommand;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\ForceJsonResponse;
use RefactorCircus\Atrium\Domains\DomainServiceProvider;
use RefactorCircus\Atrium\Support\Authorization\AtriumAbilities;
use RefactorCircus\Atrium\Support\Authorization\AtriumHistory;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Keystone\Support\Surface;

class AtriumServiceProvider extends PackageServiceProvider
{
    /**
     * The v1 config keys v2 no longer reads.
     */
    private const array REMOVED_CONFIG_KEYS = ['path', 'domain', 'middleware', 'alpine', 'logout_route'];

    /**
     * Whether this process has warned about removed config keys yet: once
     * per process, not on every boot.
     */
    private static bool $warnedAboutRemovedConfigKeys = false;

    /**
     * The dashboard checks its abilities (`atrium.gate`,
     * `atrium.abilities.*`) while `atrium.authorization.enabled` is on, the
     * default; dashboard ownership and shares are checked either way (D-020).
     */
    protected function definition(): Package
    {
        return Package::make('atrium', __NAMESPACE__)
            ->label('Atrium')
            ->authorization()
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true)
            ->feature('client', config: 'client.enabled', default: true)
            ->feature('search-classification', config: 'search.classification.enabled', default: false, strict: true)
            ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/atrium.php', 'atrium');

        $this->registerPackage();

        $this->app->singleton(Atrium::class);

        $this->app->register(DomainServiceProvider::class);

        $this->nameSurface();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->warnAboutRemovedConfigKeys();

        // The abilities Atrium checks, for a role store to list and grant (D-019).
        AtriumAbilities::define($this->app->make(Abilities::class));

        // Who reads Atrium's history, which Keen serves (v3 D-002), and its
        // route in Atrium's API group while `atrium.keen.history.routes` is
        // on (Keen 4). The tool is AtriumServer's.
        Keen::authorizeHistory('atrium', AtriumHistory::allows(...));
        $this->loadHistoryRoutes();

        $this->registerPolicies();
        $this->registerNotFoundResponses();

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'atrium');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/atrium.php' => config_path('atrium.php'),
        ], ['atrium', 'atrium-config']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/atrium'),
        ], ['atrium', 'atrium-lang']);

        // Atrium never runs its migrations itself: the host publishes them
        // (`atrium-migrations`) and runs them as its own.
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['atrium', 'atrium-migrations']);

        $this->publishes([
            __DIR__.'/../stubs' => base_path('stubs/atrium'),
        ], ['atrium', 'atrium-stubs']);

        $this->commands([
            InstallCommand::class,
        ]);
    }

    /**
     * Keen's `GET history` (`atrium.history.index`) in Atrium's API group, its
     * prefix, middleware and `atrium.` names, rendered as JSON like every
     * Atrium route. Keen adds it only while `atrium.keen.history.routes` is
     * `true`, and Keystone's group loads nothing while `atrium.routes.enabled`
     * is off or routes are cached.
     */
    private function loadHistoryRoutes(): void
    {
        Route::middleware(ForceJsonResponse::class)->group(function (): void {
            $this->loadApiRoutesFrom(function (): void {
                Keen::historyRoutes('atrium');
            });
        });
    }

    /**
     * Calls through routes named `atrium.*` come from the `atrium` surface.
     * Atrium names its prefix itself instead of relying on a default built
     * into Keystone. The surface is scoped, so every instance the container
     * builds is told, and one already built is told now.
     */
    private function nameSurface(): void
    {
        $this->app->afterResolving(Surface::class, function (Surface $surface): void {
            $surface->route('atrium.', 'atrium');
        });

        if ($this->app->resolved(Surface::class)) {
            $this->app->make(Surface::class)->route('atrium.', 'atrium');
        }
    }

    /**
     * A v1 config left in place must not be dropped silently: a guard in the
     * old `middleware` key no longer protects anything, and `routes.middleware`
     * does not inherit it.
     */
    private function warnAboutRemovedConfigKeys(): void
    {
        if (self::$warnedAboutRemovedConfigKeys) {
            return;
        }

        $config = $this->config()->get('atrium', []);

        $present = is_array($config)
            ? array_values(array_filter(self::REMOVED_CONFIG_KEYS, fn (string $key): bool => array_key_exists($key, $config)))
            : [];

        if ($present === []) {
            return;
        }

        self::$warnedAboutRemovedConfigKeys = true;

        Log::warning(sprintf(
            'Atrium 2 no longer reads the config keys [%s]; remove them from config/atrium.php. Its routes take their middleware from atrium.routes.middleware, which does not inherit the old middleware key: add your authentication guard there, before Authorize.',
            implode(', ', $present),
        ));
    }
}
