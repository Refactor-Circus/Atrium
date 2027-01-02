<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Atrium\Domains\Dashboard\Data\SaveDashboardLayoutData;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SaveDashboardLayoutAction` threw after it announced
 * `DashboardLayoutSavingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class DashboardLayoutSavingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public DashboardModel $dashboard,
        public SaveDashboardLayoutData $data,
    ) {}
}
