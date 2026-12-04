<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Integrations\Data\ScreenDeclaration;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationFeatures;
use RefactorCircus\Atrium\Domains\Integrations\Services\IntegrationRegistry;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Http\Resources\ResolvedScreenResource;
use RefactorCircus\Atrium\Domains\Screens\Services\ScreenExtensions;

/**
 * `atrium.screens.show`: a screen a suite integration declares, with the
 * `record` it was asked for and the tabs and sections other packages
 * registered for it. A screen no active integration declares is not found.
 */
#[IsReadOnly]
#[Description('A screen a suite integration declares, by key: its declaration, the record asked for, and the tabs and sections packages add to it.')]
final class ScreensShowTool extends AtriumTool
{
    public function route(): string
    {
        return 'atrium.screens.show';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'screen' => $schema->string()->description('The screen key, such as cortex.records.')->required(),
            'record' => $schema->string()->description('The record a detail screen shows, echoed back; extension resolvers receive no record.'),
            'tab' => $schema->string()->description('The screen tab to open; the built-in tab when left out or unknown.'),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $http = $this->http();

        /** @var string $key */
        $key = $this->validate($request, ['screen' => ['required', 'string']])['screen'];

        $declaration = $this->declaration($key);
        $record = $request->get('record');

        $screen = Screen::make($declaration->key)
            ->kind($declaration->kind)
            ->slots('header.actions', 'before', 'after', $declaration->kind === Screen::DETAIL ? 'aside' : 'row.actions')
            ->access(fn (string $permission, HttpRequest $request, ?Model $row): bool => Gate::forUser($request->user())
                ->allows($permission, $row === null ? [] : [$row]));

        return $this->structured(new ResolvedScreenResource(app(ScreenExtensions::class)->resolve($screen, $http))
            ->declaredAt($declaration->path, $declaration->morphType(), is_string($record) ? $record : null, $declaration->options)
            ->response($http));
    }

    /**
     * The screen's declaration, when an integration active for this user
     * declares it.
     */
    private function declaration(string $key): ScreenDeclaration
    {
        $integration = app(IntegrationRegistry::class)->forScreen($key);

        abort_if($integration === null, 404);
        abort_unless(app(IntegrationFeatures::class)->active($integration, $this->http()), 404);

        $declaration = $integration->screen($key);

        abort_if($declaration === null, 404);

        return $declaration;
    }
}
