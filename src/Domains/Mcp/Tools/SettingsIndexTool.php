<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Mcp\Concerns\ResolvesSettingsScreens;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Http\Resources\ResolvedScreenResource;
use RefactorCircus\Atrium\Domains\Settings\Data\SettingsPanelRow;
use RefactorCircus\Atrium\Domains\Settings\Http\Resources\SettingsPanelResource;
use RefactorCircus\Atrium\Domains\Settings\Services\SettingsRegistry;

/**
 * `atrium.settings.index`: the settings panels the user may see, as
 * summaries, with the `atrium.settings` list screen. Panels are registered,
 * not stored, so the gate decides.
 */
#[IsReadOnly]
#[Description('The settings panels the user may see, as summaries, with the settings list screen and the tabs and sections packages add to it.')]
final class SettingsIndexTool extends AtriumTool
{
    use ResolvesSettingsScreens;

    public function route(): string
    {
        return 'atrium.settings.index';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'tab' => $schema->string()->description('The screen tab to open; the built-in tab when left out or unknown.'),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $http = $this->http();
        $panels = array_values(app(SettingsRegistry::class)->panels($http));

        $screen = new ResolvedScreenResource($this->resolveSettingsScreen('atrium.settings', Screen::LIST))
            ->withRows(array_map(SettingsPanelRow::for(...), $panels));

        return $this->structured(SettingsPanelResource::collection($panels)
            ->additional(['screen' => $screen->resolve($http)])
            ->response($http));
    }
}
