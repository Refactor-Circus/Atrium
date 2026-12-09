<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Search\Http\Resources\SearchResultResource;
use RefactorCircus\Atrium\Domains\Search\Services\SearchRegistry;

/**
 * `atrium.search`: global search over every source the user may search. The
 * query is trimmed, then refused when shorter than `atrium.search.min_length`
 * or longer than MAX_LENGTH, before any source runs, as on the route.
 */
#[IsReadOnly]
#[Description('Search every source the user may search for a query, as the global search box does.')]
final class SearchTool extends AtriumTool
{
    /**
     * The most characters a query may have, as on the route.
     */
    public const int MAX_LENGTH = 255;

    public function route(): string
    {
        return 'atrium.search';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->description('The query, trimmed; at least atrium.search.min_length and at most '.self::MAX_LENGTH.' characters.')->required(),
        ];
    }

    protected function respond(Request $request): ResponseFactory
    {
        $http = $this->http();
        $registry = app(SearchRegistry::class);
        $query = $request->get('q');

        if (is_string($query)) {
            $request->merge(['q' => trim($query)]);
        }

        /** @var string $q */
        $q = $this->validate($request, [
            'q' => ['required', 'string', 'min:'.$registry->minLength(), 'max:'.self::MAX_LENGTH],
        ])['q'];

        return $this->structured(SearchResultResource::collection($registry->search($http, $q))->response($http));
    }
}
