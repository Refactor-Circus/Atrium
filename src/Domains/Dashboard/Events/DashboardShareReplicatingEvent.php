<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The DashboardShare `replicating` Eloquent event.
 */
final class DashboardShareReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public DashboardShareModel $share) {}

    public function model(): Model
    {
        return $this->share;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
