<?php

declare(strict_types=1);
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\AtriumServiceProvider;
use RefactorCircus\Atrium\Domains\Dashboard\Http\Controllers\DashboardController;
use RefactorCircus\Atrium\Domains\DomainServiceProvider;
use RefactorCircus\Atrium\Domains\Integrations\IntegrationsServiceProvider;
use RefactorCircus\Atrium\Domains\Mcp\AtriumServer;
use RefactorCircus\Atrium\Domains\Mcp\McpServiceProvider;
use RefactorCircus\Atrium\Domains\Mcp\Tools\AtriumTool;
use RefactorCircus\Atrium\Domains\Screens\Data\ResolvedScreen;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Data\SectionDefinition;
use RefactorCircus\Atrium\Domains\Screens\Data\TabDefinition;
use RefactorCircus\Atrium\Domains\Screens\ScreensServiceProvider;
use RefactorCircus\Atrium\Support\Tables;
use RefactorCircus\Atrium\Testing\ResetsScreenExtensions;
use RefactorCircus\Keystone\Testing\Arch;

const ATRIUM_DOMAINS = __DIR__.'/../src/Domains';

// Every Action in the source: the domains' and any outside them.
const ATRIUM_ACTIONS = [ATRIUM_DOMAINS.'/*/Actions/*.php', __DIR__.'/../src/Actions/*.php'];

arch()->preset()->php();

arch()->preset()->security();

arch('nothing is revived with unserialize()')
    ->expect('unserialize')
    ->not->toBeUsed();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\Atrium')
    ->toUseStrictTypes();

arch('domain models are named for their entity and end in Model')
    ->expect('RefactorCircus\Atrium\Domains\Dashboard\Models')
    ->classes()
    ->toExtend(Model::class)
    ->toHaveSuffix('Model');

arch('actions take their input as Data objects, not arrays')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $action): ?string {
            // Atrium's actions extend Keystone's Action, whose `execute()`
            // forwards to the action's own `handle()`.
            foreach ((new ReflectionMethod($action, 'handle'))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && $type->getName() === 'array') {
                    return $action.'::handle($'.$parameter->getName().')';
                }
            }

            return null;
        }, Arch::domainClasses('RefactorCircus\Atrium', ATRIUM_DOMAINS, 'Actions')),
    )))
    ->toBeEmpty();

arch('action input validates itself')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses('RefactorCircus\Atrium', ATRIUM_DOMAINS, 'Data')))
    ->toBeEmpty();

arch('every action dispatches a starting, a finished and a failed event')
    ->expect(fn (): array => Arch::actionEventGaps(ATRIUM_ACTIONS, failed: true))
    ->toBeEmpty();

arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(ATRIUM_ACTIONS))
    ->toBeEmpty();

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\Atrium', ATRIUM_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('requests validate once, with the Data rules, and build from what they validated')
    ->expect(fn (): array => array_values(array_filter(
        (array) glob(ATRIUM_DOMAINS.'/*/Http/Requests/*.php'),
        fn (string $path): bool => str_contains((string) file_get_contents($path), 'Data::from('),
    )))
    ->toBeEmpty();

arch('every model has a policy in the config')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\Atrium', ATRIUM_DOMAINS, 'Models'),
        (require __DIR__.'/../config/atrium.php')['policies'],
    ))
    ->toBeEmpty();

arch('the screens classes are final')
    ->expect('RefactorCircus\Atrium\Domains\Screens')
    ->classes()
    ->toBeFinal();

arch('the screens code declares strict types')
    ->expect(['RefactorCircus\Atrium\Domains\Screens', ResetsScreenExtensions::class])
    ->toUseStrictTypes();

arch('the screens value objects expose their state as public private(set)')
    ->expect(fn (): array => array_values(array_map(
        fn (ReflectionProperty $property): string => $property->class.'::$'.$property->name,
        array_filter(
            array_merge(...array_map(
                fn (string $class): array => new ReflectionClass($class)->getProperties(ReflectionProperty::IS_PUBLIC),
                [Screen::class, TabDefinition::class, SectionDefinition::class, ResolvedScreen::class],
            )),
            // Closures stay private, so only meaningful state is readable.
            fn (ReflectionProperty $property): bool => ! $property->isPrivateSet()
                || ($property->getType() instanceof ReflectionNamedType && $property->getType()->getName() === Closure::class),
        ),
    )))
    ->toBeEmpty();

arch('the screens domain provider is registered by the domain provider')
    ->expect(fn (): array => new ReflectionProperty(DomainServiceProvider::class, 'providers')->getDefaultValue())
    ->toContain(ScreensServiceProvider::class);

// Keen serves Atrium's history and holds its rule (v3 D-002); Cortex stays
// out of require-dev too.
arch('atrium requires only keystone and keen among the suite packages')
    ->expect(fn (): array => array_map(
        fn (array $packages): array => array_values(array_filter(
            array_keys($packages),
            fn (string $package): bool => in_array($package, ['refactor-circus/keystone', 'refactor-circus/keen', 'refactor-circus/cortex'], true),
        )),
        array_intersect_key(
            json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true) + ['require-dev' => []],
            ['require' => true, 'require-dev' => true],
        ),
    ))
    ->toBe(['require' => ['refactor-circus/keen', 'refactor-circus/keystone'], 'require-dev' => []]);

arch('atrium uses no suite package\'s code, only its API (AC 45)')
    ->expect('RefactorCircus\Atrium')
    ->not->toUse([
        'RefactorCircus\Almanac',
        'RefactorCircus\BoxOffice',
        'RefactorCircus\Callsheet',
        'RefactorCircus\Cortex',
        'RefactorCircus\Dromedary',
        'RefactorCircus\Guardian',
        'RefactorCircus\Heckler',
        'RefactorCircus\Impex',
        'RefactorCircus\PennantPlus',
        'RefactorCircus\Polycart',
        'RefactorCircus\Roster',
        'RefactorCircus\Showroom',
        'RefactorCircus\Tarmac',
    ]);

// AtriumServiceProvider registers Atrium's history rule and route with Keen
// (v3 D-002, AC 11) and AtriumServer offers Keen's history tool (Keen 4): the
// two files that may name it. `ignoring()` holds for this expectation alone,
// so the rule above still covers both.
arch('atrium uses keen only in its service provider and MCP server (v3 D-002, Keen 4)')
    ->expect('RefactorCircus\Atrium')
    ->not->toUse('RefactorCircus\Keen')
    ->ignoring([AtriumServiceProvider::class, AtriumServer::class]);

arch('scramble stays in the workbench: the package source uses nothing from Dedoc (AC 72)')
    ->expect('RefactorCircus\Atrium')
    ->not->toUse('Dedoc');

arch('no source or config file names Dedoc, not even as a string (AC 72)')
    ->expect(fn (): array => array_values(array_filter(
        array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), [
                ...iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)), false),
                ...iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../config', FilesystemIterator::SKIP_DOTS)), false),
            ]),
            fn (string $path): bool => str_ends_with($path, '.php'),
        )),
        fn (string $path): bool => str_contains(str_replace('\\\\', '\\', (string) file_get_contents($path)), 'Dedoc\\'),
    )))
    ->toBeEmpty();

arch('the per-package integration definitions import nothing from Pennant')
    ->expect('RefactorCircus\Atrium\Integrations')
    ->not->toUse('Laravel\Pennant');

arch('the integrations domain provider is registered by the domain provider')
    ->expect(fn (): array => new ReflectionProperty(DomainServiceProvider::class, 'providers')->getDefaultValue())
    ->toContain(IntegrationsServiceProvider::class);

arch('the history screen and audit components left for Keen')
    ->expect(fn (): array => array_values(array_filter(
        [
            ATRIUM_DOMAINS.'/History',
            __DIR__.'/../resources/views/history',
            __DIR__.'/../resources/views/components/audit-trail.blade.php',
            __DIR__.'/../resources/views/components/audit',
        ],
        file_exists(...),
    )))
    ->toBeEmpty();

arch('the source renders no views and uses no Blade')
    ->expect('RefactorCircus\Atrium')
    ->not->toUse(['view', 'Illuminate\View', 'Illuminate\Support\Facades\Blade', 'Illuminate\Support\Facades\View']);

arch('no source file calls view(), names Illuminate\View or uses Blade::')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $path): ?string {
            $tokens = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($path)),
                fn (PhpToken $token): bool => ! $token->isIgnorable(),
            ));

            foreach ($tokens as $index => $token) {
                $previous = $tokens[$index - 1] ?? null;
                $next = $tokens[$index + 1] ?? null;
                $name = ltrim($token->text, '\\');

                // A call to the global view() helper; a method or a property named view is fine.
                $callsView = $token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && strtolower($name) === 'view'
                    && $next?->text === '('
                    && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]);

                $namesView = $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CONSTANT_ENCAPSED_STRING])
                    && str_contains(str_replace('\\\\', '\\', $token->text), 'Illuminate\\View');

                $usesBlade = ($token->is(T_STRING) && $token->text === 'Blade' && $next?->is(T_DOUBLE_COLON))
                    || ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && str_ends_with($token->text, '\\Blade'));

                if ($callsView || $namesView || $usesBlade) {
                    return $path.':'.$token->line.' '.$token->text;
                }
            }

            return null;
        }, array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php'),
        ))),
    )))
    ->toBeEmpty();

arch('every controller method is a single return $request->persist()')
    ->expect(fn (): array => array_values(array_filter(
        array_merge(...array_map(function (string $file): array {
            $class = 'RefactorCircus\\Atrium\\Domains\\'.basename(dirname($file, 3)).'\\Http\\Controllers\\'.basename($file, '.php');
            $lines = file($file) ?: [];
            $violations = [];

            foreach (new ReflectionClass($class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $body = implode('', array_slice($lines, (int) $method->getStartLine(), (int) $method->getEndLine() - (int) $method->getStartLine()));

                if (preg_replace('/\s+/', '', $body) !== '{return$request->persist();}') {
                    $violations[] = $class.'::'.$method->getName();
                }
            }

            return $violations;
        }, glob(ATRIUM_DOMAINS.'/*/Http/Controllers/*.php') ?: [])),
    )))
    ->toBeEmpty();

arch('the shell reaches other domains through their data and services, never their Http classes')
    ->expect('RefactorCircus\Atrium\Domains\Navigation')
    ->not->toUse(array_map(
        fn (string $domain): string => 'RefactorCircus\\Atrium\\Domains\\'.$domain.'\\Http',
        ['Access', 'Dashboard', 'Plugins', 'Screens', 'Search', 'Settings', 'Themes', 'Widgets'],
    ));

arch('no domain uses another domain\'s requests')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $path): ?string {
            $domain = explode('/', str_replace('\\', '/', substr($path, strlen(ATRIUM_DOMAINS) + 1)))[0];
            preg_match_all('/RefactorCircus\\\\Atrium\\\\Domains\\\\(\w+)\\\\Http\\\\Requests\\\\/', (string) file_get_contents($path), $matches);
            $foreign = array_values(array_diff(array_unique($matches[1]), [$domain]));

            return $foreign === [] ? null : $path.' uses '.implode(', ', $foreign);
        }, array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ATRIUM_DOMAINS, FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php'),
        ))),
    )))
    ->toBeEmpty();

// `ignoring()` holds for the one expectation it follows, so each check names
// the abstract base it leaves out.
arch('every MCP tool is an AtriumTool')
    ->expect('RefactorCircus\Atrium\Domains\Mcp\Tools')
    ->classes()
    ->toExtend(AtriumTool::class)
    ->ignoring(AtriumTool::class);

arch('every MCP tool is final')
    ->expect('RefactorCircus\Atrium\Domains\Mcp\Tools')
    ->classes()
    ->toBeFinal()
    ->ignoring(AtriumTool::class);

arch('the MCP tools base is abstract')
    ->expect(AtriumTool::class)
    ->toBeAbstract();

arch('every MCP tool has the Tool suffix')
    ->expect('RefactorCircus\Atrium\Domains\Mcp\Tools')
    ->classes()
    ->toHaveSuffix('Tool');

arch('every MCP tool is on the server, once, and the server lists only tools')
    ->expect(function (): array {
        $tools = array_map(
            fn (string $path): string => 'RefactorCircus\\Atrium\\Domains\\Mcp\\Tools\\'.basename($path, '.php'),
            array_values(array_filter(
                glob(ATRIUM_DOMAINS.'/Mcp/Tools/*Tool.php') ?: [],
                fn (string $path): bool => basename($path) !== 'AtriumTool.php',
            )),
        );

        return [
            ...array_map(fn (string $tool): string => $tool.' is not on the server', array_diff($tools, AtriumServer::TOOLS)),
            ...array_map(fn (string $tool): string => $tool.' is on the server but is no tool', array_diff(AtriumServer::TOOLS, $tools)),
            ...array_map(fn (string $tool): string => $tool.' is on the server twice', array_keys(array_filter(array_count_values(AtriumServer::TOOLS), fn (int $count): bool => $count > 1))),
        ];
    })
    ->toBeEmpty();

arch('no other domain imports the Mcp domain: it imports theirs, as Http does')
    ->expect(array_map(
        fn (string $domain): string => 'RefactorCircus\\Atrium\\Domains\\'.$domain,
        ['Access', 'Dashboard', 'Frontend', 'Integrations', 'Navigation', 'Plugins', 'Screens', 'Search', 'Settings', 'Themes', 'Widgets'],
    ))
    ->each->not->toUse('RefactorCircus\Atrium\Domains\Mcp');

arch('MCP tools reach the domains through their actions, data, resources and services, never their requests or controllers')
    ->expect('RefactorCircus\Atrium\Domains\Mcp')
    ->not->toUse(array_merge(...array_map(
        fn (string $domain): array => [
            'RefactorCircus\\Atrium\\Domains\\'.$domain.'\\Http\\Requests',
            'RefactorCircus\\Atrium\\Domains\\'.$domain.'\\Http\\Controllers',
        ],
        ['Access', 'Dashboard', 'Frontend', 'Integrations', 'Navigation', 'Plugins', 'Screens', 'Search', 'Settings', 'Themes', 'Widgets'],
    )));

arch('the mcp domain provider is registered by the domain provider')
    ->expect(fn (): array => new ReflectionProperty(DomainServiceProvider::class, 'providers')->getDefaultValue())
    ->toContain(McpServiceProvider::class);

arch('the dashboard controller names each method for its request\'s verb')
    ->expect(fn (): array => array_values(array_filter(
        array_map(
            fn (ReflectionMethod $method): ?string => in_array($method->getName(), ['index', 'show', 'showDefault', 'store', 'update', 'destroy'], true) ? null : $method->getName(),
            new ReflectionClass(DashboardController::class)->getMethods(ReflectionMethod::IS_PUBLIC),
        ),
    )))
    ->toBeEmpty();

arch('the controllers exist for the persist rule to check')
    ->expect(fn (): array => glob(ATRIUM_DOMAINS.'/*/Http/Controllers/*.php') ?: [])
    ->not->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();

arch('only the Frontend domain renders a view: Atrium\'s one page (D-079)')
    ->expect(fn (): array => array_values(array_filter(
        array_map(fn (SplFileInfo $file): string => str_replace('\\', '/', $file->getPathname()), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
        fn (string $path): bool => str_ends_with($path, '.php') && preg_match('/->view\(/', (string) file_get_contents($path)) === 1,
    )))
    ->toHaveCount(1)
    ->each->toEndWith('src/Domains/Frontend/Http/Requests/ShowAppRequest.php');
