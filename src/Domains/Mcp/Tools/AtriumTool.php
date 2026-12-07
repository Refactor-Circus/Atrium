<?php

declare(strict_types=1);

namespace RefactorCircus\Atrium\Domains\Mcp\Tools;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use LogicException;
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Resources\DashboardResource;
use RefactorCircus\Atrium\Domains\Dashboard\Services\DashboardManager;
use RefactorCircus\Atrium\Support\Authorization\Authorization;
use RefactorCircus\Keystone\Exceptions\PackageException;
use RefactorCircus\Keystone\Mcp\Tool;
use stdClass;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The base of every Atrium MCP tool: one tool per `atrium.*` API route,
 * named after the route with dots as dashes (`atrium-dashboards-layout`).
 *
 * A tool does what its route's request does, in the same order and through
 * the same code: the `atrium.view` ability (Authorize), the dashboard looked up
 * by uuid among those the user may view (DashboardManager::findVisible), the
 * policy check, validation with the same Data `rules()`, then the same
 * action or service. It answers with the payload the route sends.
 *
 * The services take an HTTP request: the tool hands them the current one,
 * with the tool's arguments as its query and the MCP caller as its user.
 *
 * Errors are `isError` answers whose structured content is `{code, message}`
 * (and `errors`, keyed by field, for `validation`), from the status the
 * route would answer: 401 or 403 is `forbidden`, 404 `not_found`, 409
 * `conflict` and 422 `validation`. Anything else is laravel/mcp's internal
 * error, as it is a 500 over HTTP.
 */
abstract class AtriumTool extends Tool
{
    /**
     * The codes of the errors a tool answers with, by HTTP status.
     */
    public const array ERROR_CODES = [
        401 => 'forbidden',
        403 => 'forbidden',
        404 => 'not_found',
        409 => 'conflict',
        422 => 'validation',
    ];

    private ?HttpRequest $http = null;

    /**
     * The name of the API route this tool serves (`atrium.dashboards.layout`).
     */
    abstract public function route(): string;

    /**
     * Do what the route's request does, once the gate has passed.
     */
    abstract protected function respond(Request $request): Response|ResponseFactory;

    public function name(): string
    {
        return str_replace('.', '-', $this->route());
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $this->http = $this->httpRequestFor($request);

        try {
            $this->passGate();

            return $this->respond($request);
        } catch (Throwable $exception) {
            return $this->failure($exception) ?? throw $exception;
        } finally {
            $this->http = null;
        }
    }

    /**
     * The HTTP request the services are handed.
     */
    protected function http(): HttpRequest
    {
        return $this->http ?? throw new LogicException(static::class.' has no request outside handle().');
    }

    /**
     * The model the call acts as: the signed-in user, or null.
     */
    protected function actor(): ?Model
    {
        return app(DashboardManager::class)->owner($this->http());
    }

    /**
     * Refuse unless the policy from `atrium.policies` allows the ability, as
     * the route's request authorizes.
     *
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     *
     * @throws AuthorizationException
     */
    protected function authorize(string $ability, Model|string $subject, array $arguments = []): void
    {
        if (! $this->allows($ability, $subject, $arguments)) {
            throw new AuthorizationException;
        }
    }

    /**
     * @param  Model|class-string<Model>  $subject
     * @param  array<int, mixed>  $arguments
     */
    protected function allows(string $ability, Model|string $subject, array $arguments = []): bool
    {
        return Authorization::allows($this->http()->user(), $ability, $subject, $arguments);
    }

    /**
     * Validate the arguments against the rules, as the route's request does.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    protected function validate(Request $request, array $rules): array
    {
        return Validator::validate($request->all(), $rules);
    }

    /**
     * The dashboard the `dashboard` argument names by uuid, among those the
     * user may view: one they cannot see is not found, as on the routes.
     *
     * @throws ModelNotFoundException<DashboardModel>
     */
    protected function dashboard(Request $request): DashboardModel
    {
        $uuid = $this->validate($request, ['dashboard' => ['required', 'string']])['dashboard'];

        if (! is_string($uuid)) {
            throw (new ModelNotFoundException)->setModel(DashboardModel::class);
        }

        return app(DashboardManager::class)->findVisible($this->http(), $uuid)
            ?? throw (new ModelNotFoundException)->setModel(DashboardModel::class, [$uuid]);
    }

    /**
     * The share the `share` argument names by uuid, among the shares of the
     * dashboard given: a share of another dashboard is not found.
     *
     * @throws ModelNotFoundException<DashboardShareModel>
     */
    protected function share(Request $request, DashboardModel $dashboard): DashboardShareModel
    {
        $uuid = $this->validate($request, ['share' => ['required', 'string']])['share'];

        return app(DashboardManager::class)->findShareOrFail($dashboard, $uuid);
    }

    /**
     * The arguments an action's Data is built from: all of them but those
     * that name the dashboard and share acted on, which the route takes from
     * its path. Untrusted, so the Data validates them (`XData::from()`).
     *
     * @return array<string, mixed>
     */
    protected function input(Request $request): array
    {
        return Arr::except($request->all(), ['dashboard', 'share']);
    }

    /**
     * The route's JSON response as structured content: the same payload,
     * JSON objects kept as objects (an empty one stays `{}`).
     *
     * @throws JsonException
     */
    protected function structured(JsonResponse $response): ResponseFactory
    {
        $payload = json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR);

        return Response::structured($payload instanceof stdClass ? get_object_vars($payload) : ['data' => $payload]);
    }

    /**
     * A dashboard as its routes send it: the resource under `data`, and what
     * the user may do to it under `meta.abilities`.
     *
     * @return array<string, Type>
     */
    protected function dashboardSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->object(DashboardResource::schema($schema))->required(),
            'meta' => $schema->object([
                'abilities' => $schema->object([
                    'update' => $schema->boolean()->required(),
                    'delete' => $schema->boolean()->required(),
                    'share' => $schema->boolean()->required(),
                    'clone' => $schema->boolean()->required(),
                ])->description('What the user may do to the dashboard.')->required(),
            ])->required(),
        ];
    }

    /**
     * The JSON Schema of a dashboard uuid argument.
     */
    protected function dashboardArgument(JsonSchema $schema): Type
    {
        return $schema->string()->description('The dashboard\'s uuid.')->required();
    }

    /**
     * The `atrium.view` ability every API route runs last (Authorize): a guest
     * is refused, and so is a user without it.
     *
     * @throws AuthenticationException
     */
    private function passGate(): void
    {
        $response = app(Authorize::class)->handle($this->http(), fn (): SymfonyResponse => new SymfonyResponse);

        if ($response->getStatusCode() === SymfonyResponse::HTTP_UNAUTHORIZED) {
            throw new AuthenticationException;
        }
    }

    /**
     * The current request, carrying the tool's arguments as its input (so a
     * service reading `?tab=` sees the tool's `tab`), the MCP caller as its
     * user, and no route: the JSON-RPC body and route it came with are not
     * the tool's.
     */
    private function httpRequestFor(Request $request): HttpRequest
    {
        $arguments = $request->all();
        $http = HttpRequest::createFrom(app(HttpRequest::class));

        $http->query->replace($arguments);
        $http->request->replace($arguments);
        $http->setJson(new InputBag($arguments));
        $http->setRouteResolver(fn (): null => null);
        $http->setUserResolver(fn (?string $guard = null): ?Authenticatable => $request->user($guard));

        return $http;
    }

    /**
     * The error answer for a refusal the route would answer with 401, 403,
     * 404, 409 or 422; null for anything else.
     */
    private function failure(Throwable $exception): ?ResponseFactory
    {
        $status = match (true) {
            $exception instanceof ValidationException => $exception->status,
            $exception instanceof AuthenticationException => SymfonyResponse::HTTP_UNAUTHORIZED,
            $exception instanceof AuthorizationException => $exception->status() ?? SymfonyResponse::HTTP_FORBIDDEN,
            $exception instanceof ModelNotFoundException => SymfonyResponse::HTTP_NOT_FOUND,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof PackageException => $exception->render()->getStatusCode(),
            default => null,
        };

        $code = self::ERROR_CODES[$status] ?? null;

        if ($code === null) {
            return null;
        }

        $error = ['code' => $code, 'message' => $this->errorMessage($exception, $code)];

        if ($code === 'validation') {
            $error['errors'] = $exception instanceof ValidationException && $exception->errors() !== []
                ? $exception->errors()
                : new stdClass;
        }

        return Response::make(Response::error((string) json_encode($error, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
            ->withStructuredContent($error);
    }

    private function errorMessage(Throwable $exception, string $code): string
    {
        $message = match (true) {
            // Laravel's message names the model class, which callers need not see.
            $exception instanceof ModelNotFoundException => '',
            default => $exception->getMessage(),
        };

        if ($message !== '') {
            return $message;
        }

        return match ($code) {
            'not_found' => 'Not found.',
            'validation' => 'The given data was invalid.',
            'conflict' => 'The request conflicts with the current state.',
            default => 'This action is unauthorized.',
        };
    }
}
