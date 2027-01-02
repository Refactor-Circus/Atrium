<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Atrium\Domains\Dashboard\Data\ShareDashboardData;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSharedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSharingActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSharingFailedActionEvent;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Support\AudienceTypes;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

class ShareDashboardAction extends Action
{
    public function __construct(
        private readonly AudienceTypes $types,
    ) {}

    /**
     * Share a dashboard with an audience, or, when it is shared with that
     * audience already, give that one share the new permission and label
     * (D-014): a dashboard holds one share per audience. The returned share's
     * `wasRecentlyCreated` says which it was.
     *
     * @throws ValidationException keyed `dashboard`, for a global dashboard (everyone sees it already)
     * @throws ValidationException keyed `audience_type`, for an alias `atrium.audiences.types` does not declare
     * @throws ValidationException keyed `audience_id`, when no audience has that key, or it is the dashboard's owner
     */
    protected function handle(DashboardModel $dashboard, ShareDashboardData $data): DashboardShareModel
    {
        DashboardSharingActionEvent::dispatch($dashboard, $data);

        try {
            $share = $this->perform($dashboard, $data);
        } catch (Throwable $exception) {
            DashboardSharingFailedActionEvent::dispatch($exception, $dashboard, $data);

            throw $exception;
        }

        DashboardSharedActionEvent::dispatch($share);

        return $share;
    }

    private function perform(DashboardModel $dashboard, ShareDashboardData $data): DashboardShareModel
    {
        return Tables::db()->transaction(function () use ($dashboard, $data): DashboardShareModel {
            if ($dashboard->is_global) {
                throw ValidationException::withMessages([
                    'dashboard' => 'A global dashboard cannot be shared: every user sees it already.',
                ]);
            }

            $audience = $this->audience($data);

            if ($this->isOwner($dashboard, $data->audienceType, $audience)) {
                throw ValidationException::withMessages([
                    'audience_id' => 'A dashboard cannot be shared with its own owner.',
                ]);
            }

            return $dashboard->shares()->updateOrCreate(
                ['audience_type' => $data->audienceType, 'audience_id' => self::key($audience)],
                ['permission' => $data->permission, 'label' => $data->label],
            );
        });
    }

    /**
     * The audience model the share names.
     *
     * @throws ValidationException keyed `audience_type` or `audience_id`
     */
    private function audience(ShareDashboardData $data): Model
    {
        $class = $this->types->classFor($data->audienceType) ?? throw ValidationException::withMessages([
            'audience_type' => 'The audience type is not one of atrium.audiences.types.',
        ]);

        $model = new $class;

        // A key that cannot be an integer key is no audience, and would make
        // some databases fail the query rather than find nothing.
        $audience = $model->getKeyType() === 'int' && ! ctype_digit($data->audienceId)
            ? null
            : $model->newQuery()->whereKey($data->audienceId)->first();

        return $audience instanceof Model ? $audience : throw ValidationException::withMessages([
            'audience_id' => 'No '.$data->audienceType.' has this key.',
        ]);
    }

    /**
     * Whether the audience is the dashboard's owner, compared by alias and
     * key, so an alias mapped to a parent of the owner's class still counts.
     */
    private function isOwner(DashboardModel $dashboard, string $alias, Model $audience): bool
    {
        $owner = $dashboard->owner;

        return $owner instanceof Model
            && $this->types->aliasFor($owner) === $alias
            && self::key($owner) === self::key($audience);
    }

    /**
     * A model's key as shares store it: a string.
     */
    private static function key(Model $model): string
    {
        $key = $model->getKey();

        return is_int($key) || is_string($key) ? (string) $key : '';
    }
}
