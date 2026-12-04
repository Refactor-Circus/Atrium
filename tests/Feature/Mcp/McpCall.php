<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Tests\Feature\Mcp;

use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tools\ExecuteTools;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use PHPUnit\Framework\Assert;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Domains\Mcp\Tools\AtriumTool;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\StructuredSchema;

/**
 * Calls an Atrium tool the way a client reaches it, through AtriumServer's
 * tool search (`execute-tools`, Keystone's McpTools) as the signed-in user,
 * and reads its result as JSON, so the structured content compares with an
 * HTTP response's body.
 *
 * A successful structured answer is checked against the tool's
 * `outputSchema()` when it declares one: the routes with no JsonResource
 * (shell, search, settings, screens) declare none (AC 11).
 */
final class McpCall
{
    /**
     * @param  class-string<AtriumTool>  $tool
     * @param  array<string, mixed>  $arguments
     * @return array{isError: bool, structured: array<string, mixed>|null, text: list<string>}
     */
    public static function tool(string $tool, array $arguments = []): array
    {
        $response = McpTools::call(AtriumServer::class, $tool, $arguments, checkSchema: false);

        Assert::assertInstanceOf(TestResponse::class, $response);

        /** @var array<string, mixed> $raw */
        $raw = (fn (): array => $this->response->toArray())->call($response);

        /** @var array{result?: array{isError?: bool, structuredContent?: array<string, mixed>, content?: list<array{text?: string}>}, error?: array{message: string}} $payload */
        $payload = json_decode((string) json_encode($raw, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        Assert::assertArrayHasKey('result', $payload, 'The call failed outside the tool: '.($payload['error']['message'] ?? 'no result'));

        $result = $payload['result'];
        $isError = ($result['isError'] ?? false) === true;
        $structured = $result['structuredContent'] ?? null;

        if (! $isError && $structured !== null) {
            /** @var array<string, mixed> $schema */
            $schema = app($tool)->toArray()['outputSchema'] ?? [];

            if ($schema !== []) {
                Assert::assertSame([], StructuredSchema::violations($schema, $structured), $tool.' answered outside its outputSchema().');
            }
        }

        return [
            'isError' => $isError,
            'structured' => $structured,
            'text' => array_values(array_map(fn (array $content): string => $content['text'] ?? '', $result['content'] ?? [])),
        ];
    }

    /**
     * The JSON text `execute-tools` answers a call with, as a client reads it.
     * McpTools decodes it to arrays, which turns an empty object into `[]`;
     * this keeps `{}` as it went out.
     *
     * @param  class-string<AtriumTool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    public static function wire(string $tool, array $arguments = []): string
    {
        $execute = new AtriumServer(new FakeTransporter)->createContext()->tools()
            ->first(fn (mixed $candidate): bool => $candidate instanceof ExecuteTools);

        Assert::assertInstanceOf(ExecuteTools::class, $execute, 'AtriumServer offers its tools behind tool search.');

        $envelope = $execute->handle(new Request([
            'calls' => [['name' => app($tool)->name(), 'arguments' => $arguments]],
        ]));

        return (string) ($envelope[0] ?? null)?->content();
    }

    /**
     * The structured content of a successful call.
     *
     * @param  class-string<AtriumTool>  $tool
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function ok(string $tool, array $arguments = []): array
    {
        $result = self::tool($tool, $arguments);

        Assert::assertFalse($result['isError'], $tool.' failed: '.implode(' ', $result['text']));
        Assert::assertNotNull($result['structured'], $tool.' answered without structured content.');

        return $result['structured'];
    }

    /**
     * Assert the call failed with the given error code and, for `validation`,
     * errors keyed by exactly the given fields.
     *
     * @param  class-string<AtriumTool>  $tool
     * @param  array<string, mixed>  $arguments
     * @param  list<string>|null  $fields
     * @return array<string, mixed> the error's structured content
     */
    public static function fails(string $tool, array $arguments, string $code, ?array $fields = null): array
    {
        $result = self::tool($tool, $arguments);

        Assert::assertTrue($result['isError'], $tool.' succeeded where it should fail with '.$code.'.');

        $error = $result['structured'] ?? [];

        Assert::assertSame($code, $error['code'] ?? null, $tool.' failed with another code: '.json_encode($error));
        Assert::assertIsString($error['message'] ?? null);
        Assert::assertNotSame('', $error['message']);

        if ($code === 'validation') {
            Assert::assertIsArray($error['errors'] ?? null, 'A validation error carries its errors.');
        } else {
            Assert::assertArrayNotHasKey('errors', $error, 'Only a validation error carries errors.');
        }

        if ($fields !== null) {
            /** @var array<string, mixed> $errors */
            $errors = $error['errors'];

            Assert::assertSame($fields, array_keys($errors));
        }

        return $error;
    }
}
