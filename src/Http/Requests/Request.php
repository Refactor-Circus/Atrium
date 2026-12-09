<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Support\Authorization\Authorization;
use RefactorCircus\Keystone\Http\Requests\Request as BaseRequest;

/**
 * Base class for Atrium's persistable requests.
 *
 * Each request owns its validation, its authorization, and the work itself.
 * Controllers collapse to `return $request->persist();`, so logic cannot drift
 * back into them: the abstract method forces every request to own the work.
 *
 * `persist()` should call an Action rather than writing to the database
 * directly, and return a response. `authorize()` checks the model the request
 * touches against its policy from `atrium.policies` through `allows()`, on top
 * of the dashboard gate the route middleware already enforced. The policy
 * decides whatever `atrium.authorization.enabled` says: the switch lets
 * every signed-in user past Atrium's abilities, never past dashboard
 * ownership and shares (D-020).
 */
abstract class Request extends BaseRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Whether the policy from `atrium.policies` allows the signed-in user the
     * ability on the model or model class.
     *
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    protected function allows(string $ability, Model|string $subject, array $arguments = []): bool
    {
        return Authorization::allows($this->user(), $ability, $subject, $arguments);
    }
}
