<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Screens\Data\ResolvedScreen;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Services\ScreenExtensions;

/**
 * The settings pages' screens (`atrium.settings`, `atrium.settings-panel`),
 * resolved as the settings routes resolve them: a panel is not a model, so
 * neither screen has a record, and an extension's `permission()` is a Gate
 * ability asked about the row's record when there is one.
 */
trait ResolvesSettingsScreens
{
    /**
     * The HTTP request the screen extensions are resolved for.
     */
    abstract protected function http(): Request;

    protected function resolveSettingsScreen(string $key, string $kind): ResolvedScreen
    {
        $screen = Screen::standard($key, $kind)
            ->access(fn (string $permission, Request $request, ?Model $record): bool => Gate::forUser($request->user())
                ->allows($permission, $record === null ? [] : [$record]));

        return app(ScreenExtensions::class)->resolve($screen, $this->http());
    }
}
