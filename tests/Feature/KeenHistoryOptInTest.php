<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\ForceJsonResponse;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Tests\TestCase;

/**
 * Keen 4 serves a package's history only where the package opts in: Atrium
 * opts in with `atrium.keen.history.routes` and `.mcp`, both on by default,
 * read as strict booleans by Keen.
 */
final class KeenHistoryOptInTest extends TestCase
{
    protected function historyRoutesOff($app): void
    {
        $app->make(Repository::class)->set('atrium.keen.history.routes', false);
    }

    public function test_both_flags_are_on_by_default_as_booleans(): void
    {
        $this->assertTrue(config('atrium.keen.history.routes'));
        $this->assertTrue(config('atrium.keen.history.mcp'));
    }

    public function test_the_flags_read_their_env_values_as_booleans(): void
    {
        $config = $this->configFileWith(['ATRIUM_KEEN_HISTORY_ROUTES' => 'false', 'ATRIUM_KEEN_HISTORY_MCP' => '0']);

        $this->assertFalse($config['keen']['history']['routes']);
        $this->assertFalse($config['keen']['history']['mcp']);

        $config = $this->configFileWith(['ATRIUM_KEEN_HISTORY_ROUTES' => 'true', 'ATRIUM_KEEN_HISTORY_MCP' => '1']);

        $this->assertTrue($config['keen']['history']['routes']);
        $this->assertTrue($config['keen']['history']['mcp']);
    }

    public function test_the_history_route_sits_in_atriums_group_while_the_flag_is_on(): void
    {
        $history = Route::getRoutes()->getByName('atrium.history.index');

        $this->assertInstanceOf(RoutingRoute::class, $history);
        $this->assertSame('atrium/api/history', $history->uri());
        $this->assertSame([ForceJsonResponse::class, 'api', 'auth:api', Authorize::class], $history->gatherMiddleware());
    }

    #[DefineEnvironment('historyRoutesOff')]
    public function test_the_history_route_is_absent_while_the_flag_is_off(): void
    {
        $this->assertNull(Route::getRoutes()->getByName('atrium.history.index'));
    }

    public function test_the_history_tool_is_on_the_server_once_while_the_flag_is_on(): void
    {
        $server = new AtriumServer(new FakeTransporter);
        $server->createContext();

        $this->assertSame(1, array_count_values($this->toolNames($server))['list-atrium-history-tool'] ?? 0);
    }

    public function test_the_history_tool_is_not_on_the_server_while_the_flag_is_off(): void
    {
        config()->set('atrium.keen.history.mcp', false);

        $this->assertNotContains('list-atrium-history-tool', $this->toolNames(new AtriumServer(new FakeTransporter)));
        $this->assertContains('atrium-dashboards-show', $this->toolNames(new AtriumServer(new FakeTransporter)));
    }

    /**
     * The names tool search finds on a fresh context of the server.
     *
     * @return list<string>
     */
    private function toolNames(AtriumServer $server): array
    {
        $search = $server->createContext()->tools()->first(fn (mixed $tool): bool => $tool instanceof SearchTools);

        $this->assertInstanceOf(SearchTools::class, $search);

        /** @var ToolSearch $catalog */
        $catalog = (fn (): ToolSearch => $this->catalog)->call($search);

        /** @var array{tools: list<array{name: string}>} $found */
        $found = $catalog->search('', 500);

        return array_column($found['tools'], 'name');
    }

    /**
     * `config/atrium.php` evaluated with these env values.
     *
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    private function configFileWith(array $env): array
    {
        foreach ($env as $name => $value) {
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        try {
            /** @var array<string, mixed> */
            return require __DIR__.'/../../config/atrium.php';
        } finally {
            foreach (array_keys($env) as $name) {
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
    }
}
