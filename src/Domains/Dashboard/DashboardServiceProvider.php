<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;
use RefactorCircus\Atrium\Domains\Dashboard\Exceptions\InvalidAudienceException;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Dashboard\Services\Audiences;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Domains\Dashboard\Support\AudienceTypes;
use RefactorCircus\Atrium\Support\ServiceProvider;

class DashboardServiceProvider extends ServiceProvider
{
    /**
     * The services of the domain, each with its lifetime chosen on purpose:
     * the manager and the audience types hold only code and config; the
     * resolver is read from `atrium.audiences.resolver` on each resolution,
     * so a changed config applies; and Audiences memoizes the current
     * users' audiences, so it is scoped to the request (or Octane scope).
     */
    public function register(): void
    {
        $this->app->singleton(DashboardManager::class);
        $this->app->singleton(AudienceTypes::class);

        $this->app->bind(ResolvesAudiences::class, function (Application $app): ResolvesAudiences {
            $class = $app->make(Repository::class)->get('atrium.audiences.resolver');

            if (! is_string($class) || ! is_a($class, ResolvesAudiences::class, true)) {
                throw InvalidAudienceException::notAResolver(is_string($class) ? $class : get_debug_type($class));
            }

            return $app->make($class);
        });

        $this->app->scoped(Audiences::class);
    }

    public function boot(): void
    {
        Relation::morphMap([DashboardShareModel::MORPH_ALIAS => DashboardShareModel::class]);

        $this->bindRouteModels();
        $this->removeSharesOfDeletedAudiences();

        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }

    /**
     * Bind `{dashboard:uuid}` and `{widget:uuid}` on Atrium's routes, whose
     * controllers take only their request.
     *
     * A dashboard is found among those the user may view: one they cannot
     * see is not found, as one that does not exist (AC 17). A placement is
     * found through its dashboard (the route's scoped binding), so one on
     * another dashboard is not found either. Routes outside Atrium keep
     * their own parameters.
     */
    private function bindRouteModels(): void
    {
        Route::bind('dashboard', function (string $uuid, RoutingRoute $route): DashboardModel|string {
            if (! $route->named('atrium.*')) {
                return $uuid;
            }

            return $this->app->make(DashboardManager::class)->findVisible($this->app->make(Request::class), $uuid)
                ?? throw (new ModelNotFoundException)->setModel(DashboardModel::class, [$uuid]);
        });

        Route::bind('widget', function (string $uuid, RoutingRoute $route): DashboardWidgetModel|string {
            $dashboard = $route->parameter('dashboard');

            if (! $route->named('atrium.*') || ! $dashboard instanceof DashboardModel) {
                return $uuid;
            }

            $widget = $dashboard->resolveChildRouteBinding('widget', $uuid, $route->bindingFieldFor('widget') ?? 'uuid');

            return $widget instanceof DashboardWidgetModel
                ? $widget
                : throw (new ModelNotFoundException)->setModel(DashboardWidgetModel::class, [$uuid]);
        });
    }

    /**
     * Deleting an audience model (a user, a team) deletes the shares that
     * name it, one by one so each fires its events. It hooks Eloquent's
     * `deleted` event of every model rather than a prune command, so no
     * share outlives its audience, and after the delete rather than before,
     * so a delete that fails or is cancelled keeps the shares. A soft delete
     * keeps them too, until the model is force-deleted. Atrium's own models
     * are never audiences, so their deletes are skipped at once.
     */
    private function removeSharesOfDeletedAudiences(): void
    {
        Event::listen('eloquent.deleted: *', function (string $event, array $payload): void {
            $model = $payload[0] ?? null;

            if (! $model instanceof Model
                || $model instanceof DashboardModel
                || $model instanceof DashboardWidgetModel
                || $model instanceof DashboardShareModel
                || (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting())) {
                return;
            }

            try {
                $alias = $this->app->make(AudienceTypes::class)->aliasFor($model);
            } catch (InvalidAudienceException) {
                // A broken `atrium.audiences.types` must not break the host's
                // own deletes: sharing throws it where shares are used.
                return;
            }

            $key = $model->getKey();

            if ($alias === null || ! (is_int($key) || is_string($key))) {
                return;
            }

            DashboardShareModel::query()
                ->where('audience_type', $alias)
                ->where('audience_id', (string) $key)
                ->get()
                ->each(fn (DashboardShareModel $share): ?bool => $share->delete());
        });
    }
}
