<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Enums;

/**
 * What a share lets its audience do with a dashboard: `view` it, or `edit`
 * it (rename it, lay it out, change its placements' settings). Deleting and
 * sharing stay the owner's. Edit includes view.
 */
enum SharePermission: string
{
    case View = 'view';
    case Edit = 'edit';

    /**
     * Whether this permission grants at least the given one.
     */
    public function allows(self $permission): bool
    {
        return $this->rank() >= $permission->rank();
    }

    /**
     * The strongest of the given permissions, or null for none: a user with
     * several shares of one dashboard gets the most they allow.
     *
     * @param  iterable<self>  $permissions
     */
    public static function strongest(iterable $permissions): ?self
    {
        $strongest = null;

        foreach ($permissions as $permission) {
            if ($strongest === null || ! $strongest->allows($permission)) {
                $strongest = $permission;
            }
        }

        return $strongest;
    }

    private function rank(): int
    {
        return match ($this) {
            self::View => 1,
            self::Edit => 2,
        };
    }
}
