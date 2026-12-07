<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Access\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Atrium\Domains\Access\Contracts\AtriumUser;
use RefactorCircus\Atrium\Support\Authorization\AtriumAbilities;
use RefactorCircus\Atrium\Support\Authorization\Authorization;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Authorization\Contracts\Roles;
use Symfony\Component\HttpFoundation\Response;

/**
 * The last middleware of Atrium's API group: a guest gets 401, a signed-in
 * user without the `atrium.view` ability (`atrium.gate`) gets 403.
 *
 * The ability is asked of the Gate when the app defines it there, otherwise
 * of Keystone's `Permissions` (a role store such as Guardian, or the Gate's
 * `before` hooks). The v2.0 `viewAtrium` gate, when the app defines it,
 * still lets a user in (D-019). With `atrium.authorization.enabled` off,
 * every signed-in user passes (D-020).
 *
 * Atrium ships no authentication, so the host's guard runs before this. With
 * no guard there is no user, and the 401 is answered here as JSON, never
 * left to an exception handler that might redirect to a login page.
 */
class Authorize
{
    /**
     * Whether this process has logged why the fallback refused someone.
     */
    private static bool $warned = false;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return new JsonResponse(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        abort_unless($this->passes($request), Response::HTTP_FORBIDDEN, 'This action is unauthorized.');

        return $next($request);
    }

    protected function passes(Request $request): bool
    {
        if (! Authorization::enabled()) {
            return true;
        }

        $user = $request->user();
        $ability = config('atrium.gate');
        $answered = false;

        if (is_string($ability) && $ability !== '') {
            if (Gate::has($ability)) {
                if (Gate::forUser($user)->allows($ability, [$request])) {
                    return true;
                }

                $answered = true;
            } elseif (app(Permissions::class)->allows($user, $ability)) {
                return true;
            }
        }

        $legacy = AtriumAbilities::LEGACY_GATES[AtriumAbilities::VIEW];

        if ($ability !== $legacy && Gate::has($legacy)) {
            if (Gate::forUser($user)->allows($legacy, [$request])) {
                return true;
            }

            $answered = true;
        }

        // A defined gate or an installed role store has the final word.
        if ($answered || app(Roles::class)->available()) {
            return false;
        }

        return $this->fallback($request);
    }

    /**
     * With no gate defined and no role store installed (D-086): a user
     * model implementing AtriumUser
     * decides for itself; any other signed-in user gets in only in local
     * development, and is refused anywhere else, with one log line per
     * process saying how to let them in.
     */
    protected function fallback(Request $request): bool
    {
        $user = $request->user();

        if ($user instanceof AtriumUser) {
            return $user->canAccessAtrium();
        }

        if (app()->environment('local')) {
            return true;
        }

        if (! self::$warned) {
            self::$warned = true;

            Log::notice('Atrium refused a signed-in user: no gate or role store grants the atrium.view ability, and the user model does not implement RefactorCircus\\Atrium\\Domains\\Access\\Contracts\\AtriumUser. Grant atrium.view through a role store (php artisan guardian:sync-permissions), define it on the Gate (Gate::define(\'atrium.view\', fn ($user) => ...)) or implement canAccessAtrium() on the user model.');
        }

        return false;
    }
}
