<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\DashboardPermission;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardResource;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Http\Resources\ResourceCollection;
use RefactorCircus\Keystone\Packages\PackageRegistry;

class DashboardManager
{
    public function __construct(
        protected PlacementResolver $placements,
        protected PackageRegistry $packages,
    ) {}

    /**
     * Dashboards the request's user may view: their own, every global one,
     * and those shared with any of their audiences, ordered by `sort`, name,
     * then id. Their shares are loaded, so the policy checks of a listing
     * need no query each.
     *
     * @return Collection<int, DashboardModel>
     */
    public function visible(Request $request): Collection
    {
        return $this->ordered(DashboardModel::query()->visibleTo($this->owner($request)))
            ->with('shares')
            ->get();
    }

    /**
     * The dashboard with the given uuid, among those the request's user may
     * view: one they cannot see is not found, as one that does not exist.
     */
    public function findVisible(Request $request, string $uuid): ?DashboardModel
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return DashboardModel::query()
            ->visibleTo($this->owner($request))
            ->where('uuid', $uuid)
            ->first();
    }

    /**
     * The share with the given uuid, among the shares of the dashboard given:
     * a share of another dashboard is not found, as one that does not exist.
     * The share carries that dashboard, which its policy asks about.
     *
     * @throws ModelNotFoundException<DashboardShareModel>
     */
    public function findShareOrFail(DashboardModel $dashboard, mixed $uuid): DashboardShareModel
    {
        $share = is_string($uuid) && Str::isUuid($uuid)
            ? $dashboard->shares()->where('uuid', $uuid)->first()
            : null;

        if (! $share instanceof DashboardShareModel) {
            throw (new ModelNotFoundException)->setModel(DashboardShareModel::class, [is_string($uuid) ? $uuid : '']);
        }

        return $share->setRelation('dashboard', $dashboard);
    }

    /**
     * The dashboard to show when none is named: the user's own default, else
     * the first global one, else the first they may view. Null when they may
     * view none; reading never creates one. Another user's default never
     * counts, even on a dashboard shared with this one.
     */
    public function current(Request $request): ?DashboardModel
    {
        $user = $this->owner($request);

        if ($user !== null) {
            $default = $this->ordered(DashboardModel::query()->ownedBy($user)->where('is_default', true))->first();

            if ($default !== null) {
                return $default;
            }
        }

        return $this->ordered(DashboardModel::query()->where('is_global', true))->first()
            ?? $this->ordered(DashboardModel::query()->visibleTo($user))->first();
    }

    /**
     * The dashboard as the API sends it: with its placements and their data,
     * the request user's `permission` on it, and what they may do to it in
     * `meta.abilities`.
     */
    public function resource(DashboardModel $dashboard, Request $request): DashboardResource
    {
        $dashboard->load('widgets');

        return DashboardResource::make($dashboard)
            ->permission($this->permission($dashboard, $request))
            ->placementData($this->placements->eager($dashboard, $request))
            ->deniedPlacements($this->placements->denied($dashboard, $request))
            ->additional(['meta' => ['abilities' => $this->abilities($dashboard, $request)]]);
    }

    /**
     * Dashboards as the list sends them: without their placements, each with
     * the request user's `permission` on it.
     *
     * @param  Collection<int, DashboardModel>  $dashboards
     */
    public function collection(Collection $dashboards, Request $request): ResourceCollection
    {
        return DashboardResource::collection($dashboards->map(
            fn (DashboardModel $dashboard): DashboardResource => DashboardResource::make($dashboard)->permission($this->permission($dashboard, $request)),
        ));
    }

    /**
     * What the request's user is to the dashboard: its `owner`, an `edit`or
     * (an edit share, or the manage-global ability on a global dashboard,
     * as the dashboard policy decides `update`), or a `view`er.
     */
    public function permission(DashboardModel $dashboard, Request $request): DashboardPermission
    {
        if ($dashboard->isOwnedBy($this->owner($request))) {
            return DashboardPermission::Owner;
        }

        return $this->authorizer()->can($request->user(), 'update', $dashboard)
            ? DashboardPermission::Edit
            : DashboardPermission::View;
    }

    /**
     * What the request's user may do to the dashboard, as the requests that
     * change it decide: through the dashboard policy from `atrium.policies`.
     *
     * @return array{update: bool, delete: bool, share: bool, clone: bool}
     */
    public function abilities(DashboardModel $dashboard, Request $request): array
    {
        $authorizer = $this->authorizer();
        $user = $request->user();

        return [
            'update' => $authorizer->can($user, 'update', $dashboard),
            'delete' => $authorizer->can($user, 'delete', $dashboard),
            'share' => $authorizer->can($user, 'share', $dashboard),
            'clone' => $authorizer->can($user, 'clone', $dashboard),
        ];
    }

    /**
     * The model whose dashboards a request operates on, when the request has
     * an authenticated user backed by a model.
     */
    public function owner(Request $request): ?Model
    {
        $user = $request->user();

        return $user instanceof Model ? $user : null;
    }

    private function authorizer(): Authorizer
    {
        return Authorizer::for($this->packages->forOrFail(self::class));
    }

    /**
     * @param  Builder<DashboardModel>  $query
     * @return Builder<DashboardModel>
     */
    private function ordered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('name')->orderBy('id');
    }
}
