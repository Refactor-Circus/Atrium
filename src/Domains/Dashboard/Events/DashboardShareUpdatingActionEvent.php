<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Atrium\Domains\Dashboard\Data\UpdateDashboardShareData;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A share's permission or label is about to change.
 */
final class DashboardShareUpdatingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public DashboardShareModel $share,
        public UpdateDashboardShareData $data,
    ) {}
}
