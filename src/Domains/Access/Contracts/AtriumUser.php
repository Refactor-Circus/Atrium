<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Access\Contracts;

/**
 * A user model that says itself who may open Atrium (D-086): the default
 * of the `atrium.view` ability while no gate defines it (nor the v2.0
 * `viewAtrium` gate) and no role store is installed (D-019), so a host
 * without either need not define the gate for the common case.
 *
 *   class User extends Authenticatable implements AtriumUser
 *   {
 *       public function canAccessAtrium(): bool
 *       {
 *           return $this->is_admin;
 *       }
 *   }
 */
interface AtriumUser
{
    public function canAccessAtrium(): bool;
}
