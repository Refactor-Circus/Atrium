<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Who a user is, as dashboard shares see it: the audiences they belong to.
 *
 * A share names one audience by its alias from `atrium.audiences.types` and
 * its key; a user sees every dashboard shared with any of the audiences this
 * returns. Bind your own class in `atrium.audiences.resolver` to apply team
 * or role shares. Return only the audiences the user truly belongs to: a
 * share reaches everyone in its audience.
 *
 * Atrium asks once per request (or Octane scope) and per user, so a resolver
 * may query.
 */
interface ResolvesAudiences
{
    /**
     * The user's audiences, as alias => list of keys:
     * `['user' => [7], 'team' => [3, 4]]`.
     *
     * @return array<string, list<int|string>>
     */
    public function audiences(Model $user): array;
}
