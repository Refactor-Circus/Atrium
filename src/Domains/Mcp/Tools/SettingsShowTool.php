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
use RefactorCircus\Atrium\Domains\Settings\Http\Resources\SettingsPanelResource;
use RefactorCircus\Atrium\Domains\Settings\Services\SettingsRegistry;

/**
 * `atrium.settings.show`: one panel, as `{key, component, data}`, with the
 * `atrium.settings-panel` detail screen. A panel the user may not see is not
 * found, as an unknown one is.
 */
#[IsReadOnly]
#[Description('One settings panel by key, with its data and the settings panel screen with the tabs and sections packages add to it.')]
final class SettingsShowTool extends AtriumTool
{
    use ResolvesSettingsScreens;

    public function route(): string
    {
        return 'atrium.settings.show';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'panel' => $schema->string()->description('The panel key, as atrium-settings-index lists it.')->required(),
            'tab' => $schema->string()->description('The screen tab to open; the built-in tab when left out or unknown.'),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $http = $this->http();

        /** @var string $key */
        $key = $this->validate($request, ['panel' => ['required', 'string']])['panel'];

        $panel = app(SettingsRegistry::class)->find($http, $key);

        abort_if($panel === null, 404);

        $screen = new ResolvedScreenResource($this->resolveSettingsScreen('atrium.settings-panel', Screen::DETAIL));

        return $this->structured(new SettingsPanelResource($panel)->withData()
            ->additional(['screen' => $screen->resolve($http)])
            ->response($http));
    }
}
