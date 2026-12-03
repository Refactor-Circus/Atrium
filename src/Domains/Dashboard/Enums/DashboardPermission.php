<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Enums;

/**
 * What the current user may do with a dashboard, as its payload's
 * `permission` says: `owner` of their own, `edit` when they may change it
 * (an edit share, or the manage-global ability on a global one), `view`
 * otherwise.
 */
enum DashboardPermission: string
{
    case Owner = 'owner';
    case Edit = 'edit';
    case View = 'view';
}
