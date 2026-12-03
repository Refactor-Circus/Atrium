<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsCloneTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDefaultTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsLayoutTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesDestroyTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsSharesUpdateTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsStoreTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsUpdateTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\DashboardsWidgetsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ScreensShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SearchTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsIndexTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\SettingsShowTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\ShellTool;
use RefactorCircus\Atrium\Domains\Mcp\Tools\WidgetsIndexTool;

/*
 * Each tool's annotations (AC 12) and output schema (AC 11), tool by tool.
 *
 * Read tools are read-only; destroy and unshare are destructive; update,
 * layout, shares.update and the default route are idempotent (the default
 * route, a read, is both). Clone and shares.store carry none. Tools that
 * answer with a JsonResource declare an outputSchema from its schema(); the
 * shell, search, settings and screens tools send their payload as it is,
 * with none.
 */

const MCP_TOOL_TABLE = [
    // tool => [annotations, has an outputSchema]
    ShellTool::class => [[IsReadOnly::class], false],
    SettingsIndexTool::class => [[IsReadOnly::class], false],
    SettingsShowTool::class => [[IsReadOnly::class], false],
    SearchTool::class => [[IsReadOnly::class], false],
    ScreensShowTool::class => [[IsReadOnly::class], false],
    WidgetsIndexTool::class => [[IsReadOnly::class], true],
    DashboardsDefaultTool::class => [[IsReadOnly::class, IsIdempotent::class], true],
    DashboardsIndexTool::class => [[IsReadOnly::class], true],
    DashboardsStoreTool::class => [[], true],
    DashboardsShowTool::class => [[IsReadOnly::class], true],
    DashboardsUpdateTool::class => [[IsIdempotent::class], true],
    DashboardsDestroyTool::class => [[IsDestructive::class], false],
    DashboardsLayoutTool::class => [[IsIdempotent::class], true],
    DashboardsWidgetsShowTool::class => [[IsReadOnly::class], true],
    DashboardsCloneTool::class => [[], true],
    DashboardsSharesIndexTool::class => [[IsReadOnly::class], true],
    DashboardsSharesStoreTool::class => [[], true],
    DashboardsSharesUpdateTool::class => [[IsIdempotent::class], true],
    DashboardsSharesDestroyTool::class => [[IsDestructive::class], false],
];

it('holds every server tool in the table', function (): void {
    $table = array_keys(MCP_TOOL_TABLE);
    $tools = AtriumServer::TOOLS;

    sort($table);
    sort($tools);

    expect($tools)->toBe($table);
});

it('marks each tool with exactly its annotations', function (string $tool, array $expected): void {
    $annotations = [IsReadOnly::class, IsDestructive::class, IsIdempotent::class, IsOpenWorld::class];

    $present = array_values(array_filter(
        $annotations,
        fn (string $annotation): bool => new ReflectionClass($tool)->getAttributes($annotation) !== [],
    ));

    expect($present)->toBe(array_values(array_intersect($annotations, $expected)));
})->with(array_map(fn (array $row, string $tool): array => [$tool, $row[0]], MCP_TOOL_TABLE, array_keys(MCP_TOOL_TABLE)));

it('sends the annotations in the tool listing', function (string $tool, array $expected): void {
    $annotations = app($tool)->toArray()['annotations'];

    expect($annotations['readOnlyHint'] ?? false)->toBe(in_array(IsReadOnly::class, $expected, true))
        ->and($annotations['destructiveHint'] ?? false)->toBe(in_array(IsDestructive::class, $expected, true))
        ->and($annotations['idempotentHint'] ?? false)->toBe(in_array(IsIdempotent::class, $expected, true));
})->with(array_map(fn (array $row, string $tool): array => [$tool, $row[0]], MCP_TOOL_TABLE, array_keys(MCP_TOOL_TABLE)));

it('declares an outputSchema only for a tool that answers with a resource', function (string $tool, bool $declares): void {
    expect(array_key_exists('outputSchema', app($tool)->toArray()))->toBe($declares);
})->with(array_map(fn (array $row, string $tool): array => [$tool, $row[1]], MCP_TOOL_TABLE, array_keys(MCP_TOOL_TABLE)));

it('names each tool after its route, with dots as dashes', function (string $tool): void {
    $instance = app($tool);

    expect($instance->name())->toBe(str_replace('.', '-', $instance->route()))
        ->and($instance->route())->toStartWith('atrium.');
})->with(array_keys(MCP_TOOL_TABLE));
