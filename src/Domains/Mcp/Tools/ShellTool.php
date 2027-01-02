<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Atrium;
use RefactorCircus\Atrium\Domains\Integrations\Data\RegisteredIntegration;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationFeatures;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationRegistry;
use RefactorCircus\Atrium\Domains\Navigation\Http\Resources\ShellResource;
use RefactorCircus\Atrium\Domains\Navigation\Services\NavigationRegistry;
use RefactorCircus\Atrium\Domains\Search\Services\SearchRegistry;
use RefactorCircus\Atrium\Domains\Settings\Services\SettingsRegistry;
use RefactorCircus\Atrium\Domains\Themes\Services\ThemeRegistry;

/**
 * `atrium.shell`: the app, the user, the navigation they may see, the
 * themes, the settings panels, search and the integrations with their
 * feature flags. It reads registries only, so the gate decides.
 */
#[IsReadOnly]
#[Description('The Atrium shell: the app name, the signed-in user, the navigation they may see, the themes, the settings panels, search settings and the suite integrations with their feature flags.')]
final class ShellTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.shell';
    }

    protected function respond(Request $request): ResponseFactory
    {
        $http = $this->http();
        $themes = app(ThemeRegistry::class);
        $name = config('app.name');
        $user = $http->user();
        $perSource = config('atrium.search.results.per_source');

        return $this->structured(new ShellResource([
            'app_name' => is_string($name) ? $name : '',
            'user' => $user instanceof Authenticatable ? $user : null,
            'locale' => app()->getLocale(),
            'api_version' => Atrium::API_VERSION,
            'sections' => array_values(app(NavigationRegistry::class)->sections($http)),
            'themes' => array_values($themes->all()),
            'default_theme' => $themes->default(),
            'switchable' => $themes->switchable($http),
            'panels' => array_values(app(SettingsRegistry::class)->panels($http)),
            'min_length' => app(SearchRegistry::class)->minLength(),
            'per_source' => is_int($perSource) ? $perSource : null,
            'integrations' => $this->integrations(),
        ])->response($http));
    }

    /**
     * Each registered integration, with its feature flags for this user.
     *
     * @return list<array{integration: RegisteredIntegration, active: bool, features: array<string, bool>}>
     */
    private function integrations(): array
    {
        $features = app(IntegrationFeatures::class);
        $http = $this->http();

        return array_values(array_map(function (RegisteredIntegration $integration) use ($features, $http): array {
            $states = $features->states($integration, $http);

            return [
                'integration' => $integration,
                'active' => $features->active($integration, $http),
                'features' => $states,
            ];
        }, app(IntegrationRegistry::class)->all()));
    }
}
