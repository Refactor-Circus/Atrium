<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Support\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;

/**
 * Who may read Atrium's history, which Keen serves at
 * `GET {atrium.routes.prefix}/history` and as `list-atrium-history-tool`
 * (v3 D-002). `AtriumServiceProvider::boot()` gives it to Keen as Atrium's
 * history rule; Keen hands it the signed-in user and the subject asked
 * about.
 *
 * A guest is refused. The whole history (no subject) needs
 * `atrium.audit.view`, asked like Atrium's other abilities: of the bound
 * `Permissions`, then of the Gate when the app defines it there; while
 * `atrium.authorization.enabled` is off every signed-in user has it. One
 * record's history follows that record's `view` policy, and a record that
 * is gone (its class) `viewAny`, whatever the switch says, as dashboard
 * ownership and shares always do (D-020).
 */
final class AtriumHistory
{
    /**
     * @param  Model|class-string<Model>|null  $subject
     */
    public static function allows(?Authenticatable $user, Model|string|null $subject): bool
    {
        if ($user === null) {
            return false;
        }

        if ($subject === null) {
            return self::readsWholeHistory($user);
        }

        return Authorization::allows($user, $subject instanceof Model ? 'view' : 'viewAny', $subject);
    }

    private static function readsWholeHistory(Authenticatable $user): bool
    {
        if (! Authorization::enabled()) {
            return true;
        }

        $ability = AtriumAbilities::AUDIT_VIEW;

        return app(Permissions::class)->allows($user, $ability)
            || (Gate::has($ability) && Gate::forUser($user)->allows($ability));
    }
}
