<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;

/**
 * A host's resolver: the user, and every team they belong to. It counts its
 * calls, so a test can prove Atrium asks once per request.
 */
final class TeamAudienceResolver implements ResolvesAudiences
{
    public static int $calls = 0;

    public function audiences(Model $user): array
    {
        self::$calls++;

        /** @var list<int> $teams */
        $teams = Team::query()
            ->whereHas('members', fn ($query) => $query->whereKey($user->getKey()))
            ->pluck('id')
            ->all();

        return [
            'user' => [$user->getKey()],
            'team' => $teams,
        ];
    }
}
