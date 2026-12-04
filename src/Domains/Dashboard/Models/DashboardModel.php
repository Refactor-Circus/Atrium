<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use RefactorCircus\Atrium\Domains\Dashboard\Services\Audiences;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A dashboard: owned by one user, or global (`is_global`, no owner) and seen
 * by everyone. An owner shares it with audiences through its shares.
 *
 * Its public identity is `uuid`, generated on create: routes, inputs and
 * payloads name a dashboard by it (D-006). The integer `id` stays the
 * primary key and never leaves the package.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string|null $owner_type
 * @property int|string|null $owner_id
 * @property bool $is_default
 * @property bool $is_global
 * @property int $sort
 * @property int $version moved on by every layout or meta update, so a client saving from a stale copy is refused
 */
class DashboardModel extends Model
{
    use DispatchesModelEvents;
    use HasUuids;

    protected $guarded = [];

    /**
     * The column defaults, so a dashboard just created reads as it is stored.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_default' => false,
        'is_global' => false,
        'sort' => 0,
        'version' => 1,
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_global' => 'boolean',
        'sort' => 'integer',
        'version' => 'integer',
    ];

    public function getTable(): string
    {
        return Tables::name('dashboards');
    }

    /**
     * Only `uuid` is generated: the primary key stays the integer `id`.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<DashboardWidgetModel, $this>
     */
    public function widgets(): HasMany
    {
        return $this->hasMany(DashboardWidgetModel::class, 'dashboard_id')->orderBy('sort');
    }

    /**
     * @return HasMany<DashboardShareModel, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(DashboardShareModel::class, 'dashboard_id');
    }

    /**
     * Dashboards the user can see: their own, every global one, and those
     * shared with any of their audiences. A guest sees the global ones.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeVisibleTo(Builder $query, ?Model $user): Builder
    {
        $audiences = app(Audiences::class)->of($user);

        return $query->where(function (Builder $query) use ($user, $audiences): void {
            $query->where('is_global', true);

            if ($user !== null) {
                $query->orWhere(function (Builder $query) use ($user): void {
                    $query->where('owner_type', $user->getMorphClass())
                        ->where('owner_id', $user->getKey());
                });
            }

            if ($audiences !== []) {
                $query->orWhereHas('shares', function (Builder $query) use ($audiences): void {
                    /** @var Builder<DashboardShareModel> $query */
                    $query->forAudiences($audiences);
                });
            }
        });
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeOwnedBy(Builder $query, Model $owner): Builder
    {
        return $query->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->getKey());
    }

    public function isOwnedBy(?Model $owner): bool
    {
        if ($owner === null || $this->owner_type === null) {
            return false;
        }

        return $this->owner_type === $owner->getMorphClass()
            && (string) $this->owner_id === (string) $owner->getKey();
    }
}
