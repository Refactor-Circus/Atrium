<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Services;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;

/**
 * The audiences of the users a request asks about, memoized.
 *
 * Every visibility query and policy check asks here, so the bound resolver
 * runs once per user in a request however many dashboards are checked. It
 * is bound `scoped`: Octane and queue workers start each request or job with
 * a fresh one, so a membership change is seen on the next request.
 */
final class Audiences
{
    /**
     * @var array<string, array<string, list<string>>>
     */
    private array $resolved = [];

    public function __construct(private readonly ResolvesAudiences $resolver) {}

    /**
     * The user's audiences, as alias => list of keys, the keys as strings
     * (shares store them so, for integer, uuid and ulid keys alike). Empty
     * for a guest.
     *
     * @return array<string, list<string>>
     */
    public function of(?Model $user): array
    {
        if ($user === null) {
            return [];
        }

        $key = $user->getKey();
        $identity = $user->getMorphClass()."\0".(is_scalar($key) ? (string) $key : '');

        return $this->resolved[$identity] ??= $this->normalize($this->resolver->audiences($user));
    }

    /**
     * @param  array<string, list<int|string>>  $audiences
     * @return array<string, list<string>>
     */
    private function normalize(array $audiences): array
    {
        $normalized = [];

        foreach ($audiences as $alias => $keys) {
            $keys = array_values(array_unique(array_map(strval(...), $keys)));

            if ($keys !== []) {
                $normalized[$alias] = $keys;
            }
        }

        return $normalized;
    }
}
