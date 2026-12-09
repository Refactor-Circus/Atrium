<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Atrium's two kinds of check (D-020).
 *
 * Its abilities (`atrium.gate`, `atrium.abilities.*`) are checked while
 * `atrium.authorization.enabled` is on, the default; off, every signed-in
 * user has them, as in every package of the suite.
 *
 * Dashboard ownership and shares are not abilities: the dashboard policies
 * from `atrium.policies` always decide who sees and changes a dashboard,
 * whatever the switch says, so one user never edits another's personal
 * dashboard. That is why Atrium asks the Gate here rather than through
 * Keystone's `Authorizer`, which lets every call through while the switch
 * is off.
 */
final class Authorization
{
    /**
     * Whether Atrium checks its abilities: `atrium.authorization.enabled`
     * (or a plain `atrium.authorization` bool from an older config), on when
     * absent.
     */
    public static function enabled(): bool
    {
        return app(PackageRegistry::class)->get('atrium')->authorizes();
    }

    /**
     * Whether the dashboard policies allow the user an ability on a model,
     * or on a model class for abilities such as `create`. A guest, or a user
     * not backed by a model, is refused.
     *
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    public static function allows(?Authenticatable $user, string $ability, Model|string $subject, array $arguments = []): bool
    {
        return $user instanceof Model && Gate::forUser($user)->allows($ability, [$subject, ...$arguments]);
    }
}
