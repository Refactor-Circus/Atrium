<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A dashboard was shared with an audience: the share was created, or the
 * existing one for that audience took the new permission and label.
 */
final class DashboardSharedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DashboardShareModel $share,
    ) {}
}
