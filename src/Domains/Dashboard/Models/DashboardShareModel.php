<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RefactorCircus\Atrium\Domains\Dashboard\Enums\SharePermission;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One dashboard shared with one audience: a user, a team, anything
 * `atrium.audiences.types` declares.
 *
 * The audience is stored by its alias from that config (`user`, `team`) and
 * its key as a string, so integer, uuid and ulid keys all fit and a host can
 * point an alias at another model without rewriting rows. The `label` is
 * what whoever shared it typed, never read from the audience. Its public
 * identity is `uuid`; it is stored under the morph alias
 * `atrium.dashboard_share`.
 *
 * Shares go with their dashboard (a cascading foreign key) and with their
 * audience: deleting an audience model deletes its shares (see
 * DashboardServiceProvider).
 *
 * @property int $id
 * @property string $uuid
 * @property int $dashboard_id
 * @property string $audience_type
 * @property string $audience_id
 * @property SharePermission $permission
 * @property string $label
 * @property-read DashboardModel $dashboard
 */
class DashboardShareModel extends Model
{
    use DispatchesModelEvents;
    use HasUuids;

    /**
     * The morph alias shares are stored under.
     */
    public const string MORPH_ALIAS = 'atrium.dashboard_share';

    protected $guarded = [];

    protected $casts = [
        'permission' => SharePermission::class,
        'audience_id' => 'string',
    ];

    public function getTable(): string
    {
        return Tables::name('dashboard_shares');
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
     * @return BelongsTo<DashboardModel, $this>
     */
    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(DashboardModel::class, 'dashboard_id');
    }

    /**
     * Shares with any of the given audiences, as Audiences::of() returns
     * them. No audiences matches no share.
     *
     * @param  Builder<$this>  $query
     * @param  array<string, list<string>>  $audiences
     * @return Builder<$this>
     */
    public function scopeForAudiences(Builder $query, array $audiences): Builder
    {
        if ($audiences === []) {
            return $query->whereKey([]);
        }

        return $query->where(function (Builder $query) use ($audiences): void {
            foreach ($audiences as $alias => $keys) {
                $query->orWhere(function (Builder $query) use ($alias, $keys): void {
                    $query->where('audience_type', $alias)->whereIn('audience_id', $keys);
                });
            }
        });
    }

    /**
     * Whether the share is with one of the given audiences.
     *
     * @param  array<string, list<string>>  $audiences
     */
    public function reaches(array $audiences): bool
    {
        return in_array($this->audience_id, $audiences[$this->audience_type] ?? [], true);
    }
}
