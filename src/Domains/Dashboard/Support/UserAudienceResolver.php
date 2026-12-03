<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Support;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;

/**
 * The default resolver: a user is only themselves, under the alias their
 * model is declared as in `atrium.audiences.types` (`user` by default).
 * Shares with teams or roles need a host resolver.
 */
final readonly class UserAudienceResolver implements ResolvesAudiences
{
    public function __construct(private AudienceTypes $types) {}

    public function audiences(Model $user): array
    {
        $alias = $this->types->aliasFor($user);
        $key = $user->getKey();

        if ($alias === null || ! (is_int($key) || is_string($key))) {
            return [];
        }

        return [$alias => [$key]];
    }
}
