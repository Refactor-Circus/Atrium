<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares;

use Illuminate\Http\Response;
use RefactorCircus\Atrium\Domains\Dashboard\Actions\UnshareDashboardAction;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Requests\Shares\Concerns\ResolvesRouteShare;
use RefactorCircus\Atrium\Http\Requests\Request;

/**
 * Removes one share, named by its uuid.
 */
final class DeleteDashboardShareRequest extends Request
{
    use ResolvesRouteShare;

    public function authorize(): bool
    {
        return $this->allows('delete', $this->share());
    }

    public function persist(): Response
    {
        app(UnshareDashboardAction::class)->execute($this->share());

        return response()->noContent();
    }
}
