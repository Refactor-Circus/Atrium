# Build: Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Group 1 (salvaged)

**Found.** No `index.lock` and no merge or rebase in progress. The first build agent left all of the group's work uncommitted: every listed file was modified, and `src/Support/Authorization/AtriumHistory.php` and `tests/Feature/HistoryPermissionTest.php` were new and untracked. I checked it against the spec:

- `composer.json`: keystone `^3.0`, keen `^3.0`, a Keen VCS repository, branch alias `3.0.x-dev`. Cortex is in neither `require` nor `require-dev`. `composer.lock` is not tracked.
- `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)` passes `$package` to the parent inside the `ForceJsonResponse` group.
- `AtriumAbilities::AUDIT_VIEW` (`atrium.audit.view`) has a description and is granted to `admin`. `AtriumHistory::allows()` refuses a guest. For the whole history it asks the bound `Permissions`, then the Gate, which is the same check as `Policy::managesGlobal()`, and it lets every signed-in user through while `Authorization::enabled()` is off. For a model it asks `view`, and for a class-string `viewAny`. `AtriumServiceProvider::boot()` is the only `src/` file that names Keen.
- `config/atrium.php`: the `audit` banner was rewritten. A new `cortex` section after `audit` names the dashboard-writing tools in its banner.
- `Parity::EXCLUDED` and `AtriumOpenApi::documents()` both exclude `atrium.history.index`. The OpenAPI document reads `Parity::EXCLUDED`.
- Tests: `TestCase` loads `KeenServiceProvider`. The counting tests in `DashboardApiTest` and `SharingMigrationTest` turn `atrium.audit.enabled` off. `HistoryRemovedTest` no longer imports `Keystone\Audit`. `PermissionsTest`, `ConfigTest`, `NoPackageCodeTest` and the ArchTest were updated, and `HistoryPermissionTest` covers AC 10 through `atrium.history.index`.

**Changed during salvage.**

- `tests/ArchTest.php`: `->ignoring(AtriumServiceProvider::class)` had exempted the provider from every suite namespace. I split the rule: the provider stays barred from the other suite packages, and only the new Keen rule ignores it (AC 11).
- `tests/Feature/HistoryPermissionTest.php`: added a missing blank line between two tests.

**Checked.** The AC 5 grep prints nothing. `routes/` does not exist, and `UPGRADE.md` is group 2's. `openapi.json`, `ui/` and `dist/` are unchanged.

**Committed.** The group's 17 listed paths, plus `tasks.md` and this note. Tasks 1.1 to 1.6 are ticked.

**Left.**

- 1.7, running `vendor/bin/pest`: this salvage was told not to run the suite, so the gate runs it.
- Three test files outside the group's list hold uncommitted edits from the first agent: `tests/Feature/Api/AuthApiTest.php`, `tests/Feature/Api/RoutesApiTest.php` and `tests/Feature/Mcp/ParityTest.php`. They let Keen's `atrium.history.index` route through the "every `atrium.*` route is Atrium's" checks, and `ParityTest` asserts the new `Parity::EXCLUDED`. I did not commit them because they are outside the group's paths. From reading the code (not run), without them `RoutesApiTest` and `ParityTest` would fail, and `AuthApiTest` likely too, now that Keen is loaded. They need committing with this group, or an explicit owner.

## Group 1

Task 1.6b (D-004), and 1.7 left to the gate. The first agent's uncommitted edits to the three test files were gone from the worktree. I wrote the tests again against D-004.

**Files.**

- `src/Testing/Parity.php`: `EXCLUDED` is back to `['atrium.app', 'atrium.assets', 'atrium.mcp']`. The new `Parity::owns(Route $route): bool` is true when the route's controller (`getControllerClass()`) is under `Parity::NAMESPACE` (`RefactorCircus\Atrium\`). A closure, or another package's controller, is not Atrium's. `apiRoutes()` keeps the named `atrium.*` routes that are not plugin routes, not in `EXCLUDED`, and that `owns()`.
- `tests/Feature/Mcp/ParityTest.php`: the test that `EXCLUDED` is the three page, assets and MCP routes stays. New tests check that Atrium's routes are owned, and that Keen's `atrium.history.index` (at `atrium/api/history`) is not owned, is not in `EXCLUDED` and leaves `check()` clean. Two fixture routes in Atrium's group are also not owned and need no tool: a `Route::redirect` (Laravel's `RedirectController`) and a closure. The "new API route with no tool" test now uses an Atrium controller (`ShellController@show`), since a closure route is no longer Atrium's.
- `tests/Feature/Api/AuthApiTest.php`: `everyRoute()` selects with `Parity::owns()` or the `Parity::PLUGIN_ROUTES` prefix, minus `Parity::EXCLUDED`, instead of its own name list. It still counts 20 routes.
- `tests/Feature/Api/RoutesApiTest.php`: the local `PAGE_ROUTES` list is gone. The shared `isAtriums()` check (not in `Parity::EXCLUDED`, and `Parity::owns()` or a plugin route) selects the routes for the route, prefix and middleware tests. A new test checks that Keen's history route sits at `atrium/api/history` but is not Atrium's.
- `workbench/app/OpenApi/AtriumOpenApi.php`: `documents()` used to read `Parity::EXCLUDED`, so it would have lost the history exclusion. It now excludes `[...Parity::EXCLUDED, ...self::FOREIGN]`, where `FOREIGN = ['atrium.history.index']` (AC 12). `OpenApiTest`, which is outside this group, filters `route:list --json` output by name through `documents(string)`, so the document keeps a name list rather than calling `owns()`. `openapi.json` does not change.

**Checked.** Pint passes on the changed files and `composer analyse` (PHPStan) passes. I did not run the Pest suite, as instructed; the gate runs it (1.7). The AC 5 grep terms appear in none of the changes.

**Deviations.** None.

## Group 1

Retry for 1.6b (D-004) and 1.7. The previous attempt had already committed all of 1.6b (81feba0), and the worktree was clean. I checked it against D-004 and changed no code.

**Checked.**

- `Parity::EXCLUDED` is `['atrium.app', 'atrium.assets', 'atrium.mcp']`, with no `atrium.history.index` entry. `Parity::owns(Route $route): bool` checks the controller namespace (`RefactorCircus\Atrium\`). `apiRoutes()` selects with it, and so do `AuthApiTest::everyRoute()` and `RoutesApiTest::isAtriums()`. Neither test has its own name list.
- Keen adds `atrium.history.index` through Keystone's `loadApiRoutesFrom($routes, $package)`, which honours Atrium's `routes.enabled`. So `RoutesApiTest::test_disabled_routes_register_nothing` still holds with Keen loaded.
- Ran only the three files this task changed, not the full suite (the gate runs that): `ParityTest`, `AuthApiTest` and `RoutesApiTest`. All 29 tests passed (1339 assertions).

**Left as is.** `workbench/app/OpenApi/AtriumOpenApi.php` keeps `FOREIGN = ['atrium.history.index']`. `OpenApiTest` is outside this group. It filters route names that come from a separate `testbench route:list` process through `documents(string $name)`, so a check by controller there would need a route lookup in a second router. If the suite wants the document to follow D-004 too, `OpenApiTest` needs to pass routes rather than names.

**Files.** This note only.

**Deviations.** None.
