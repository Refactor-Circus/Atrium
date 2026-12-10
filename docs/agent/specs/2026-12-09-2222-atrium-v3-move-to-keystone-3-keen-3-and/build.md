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

## Group 2

Release docs (AC 14 to 17).

**Files.**

- `tests/Feature/DocsTest.php`: five tests, written first. The CHANGELOG's "Unreleased" starts with "To be released as v3.0.0" and has Breaking, Added and Changed (AC 14). `UPGRADE.md`'s "Upgrading to 3.0 from 2.x" names `atrium.audit.view`, `list-atrium-history-tool` and `ATRIUM_CORTEX_ENABLED`, plus the require, migrate, Guardian, `keen.history`, `atrium.audit.enabled`, `Authorize::class`, middleware-list and no-rebuild steps (AC 15). The README and the skill no longer say "requires only" Keystone, and they name `refactor-circus/keen` and `UPGRADE.md`. The README's "MCP server", "The API", "Permissions" and "Configuration" sections and the skill cover the history permission, Keen's route and tool, and the Cortex switch (AC 16).
- `CHANGELOG.md`: the v3.0.0 entry. Breaking: Keystone `^3.0` and Keen `^3.0`, `atrium.audit.view`, and the `routes.middleware` fallback. Added: the `cortex` section and the ability. Changed: Keen's route and tool (with D-004's `Parity::owns()`), the Cortex offering, and the `loadApiRoutesFrom()` signature.
- `UPGRADE.md` (new): six steps. Require and migrate, grant `atrium.audit.view` (with a table of the rule), history served by Keen, Cortex and `ATRIUM_CORTEX_ENABLED`, `routes.middleware` as a list, and no module rebuild. Then a note for code that extends Atrium.
- `README.md`: the `UPGRADE.md` pointer and Keen in "Installation". The "requires only Keystone" lines now name Keystone and Keen. New subsections: "Atrium's history, served by Keen" (in "The API"), "Atrium's history tool" and "Cortex agents" (in "MCP server"), and "Who reads the history" (in "Permissions"). The `atrium.audit.view` row, the `routes.middleware`, `audit.enabled` and `cortex.enabled` config rows, and `Parity::owns()` in the Parity paragraph.
- `resources/boost/skills/atrium-development/SKILL.md`: the release line, the Keystone and Keen requirement and the `UPGRADE.md` pointer, a "History (served by Keen)" block, the middleware-list rule, the Cortex switch in the MCP section, and the `audit` and `cortex` config keys.

**Checked.** The README and the skill never write Keen's route name, because `DocsTest` forbids `atrium.history` in them. They use `GET history` and `GET {atrium.routes.prefix}/history` instead. The AC 5 grep prints nothing (`routes/` does not exist). `DocsTest` alone passes (120 tests) and Pint passes on it. I did not run the full suite: the gate runs `composer test` (2.5).

**Deviations.** None in this group. `docs/agent/standards/atrium/integrations.md` still says Atrium's `src/` names no `\Keen` and `require` lists only Keystone, and D-002 now overrides both. That file is outside this group, and `standards-feedback.md` has no row for this spec yet.

## Group 2

This is a retry of 2.1 to 2.5. The previous attempt had committed the whole group (b686504) and left the worktree clean. I checked that commit against AC 14 to 16 and changed no docs or tests.

**Checked.**

- `CHANGELOG.md`: "Unreleased" opens with "To be released as v3.0.0" and has Breaking (Keystone `^3.0` and Keen `^3.0`, `atrium.audit.view`, the `routes.middleware` fallback to `['api', 'auth:api']`), Added (the `cortex` section with `ATRIUM_CORTEX_ENABLED`, and the `atrium.audit.view` ability) and Changed (Keen's route and `list-atrium-history-tool`, and the Cortex offering behind `atrium.cortex.enabled`).
- `UPGRADE.md`: "Upgrading to 3.0 from 2.x" covers each step AC 15 lists. Require Atrium 3 and migrate. Grant `atrium.audit.view`, with `guardian:sync-permissions`. Keen serves the history (route, tool, `keen.history`, `atrium.audit.enabled`, keep `Authorize`). Cortex and `ATRIUM_CORTEX_ENABLED`. `routes.middleware` must be a list. Front-end modules need no rebuild.
- `README.md` and the Boost skill: they name Keystone and Keen as required, point to `UPGRADE.md`, and cover the history permission, Keen's route and tool, and the Cortex switch in "MCP server", "The API" and "Permissions".
- `tests/Feature/DocsTest.php` asserts all of the above, including the heading, `atrium.audit.view`, `list-atrium-history-tool` and `ATRIUM_CORTEX_ENABLED`.
- The AC 5 grep prints nothing.

**Tests.** Not run here, as instructed. The gate runs `composer test` (2.5).

**Files.** This note only.

**Deviations.** None.

## Rework round 1

**Finding (blocker, tests).** 110 Pest tests failed with Keen loaded. All of them had one cause. Atrium discovers front-end modules and integration manifests in the real Composer install (`ModuleDiscovery` over `vendor/composer/installed.json`), and that install now has Keen (`extra.atrium`, key `keen`). Before this spec, no `keen.routes.*` config existed and Keen did not register. With Keen's provider loaded, its config gives it an API base, so its integration registered at boot. That added the `keen` entry to every exact registry, the Audit log and History nav items, Keen's screens and hooks, and Keen's script on the page (`AppPageTest`'s nonce count). The failures outside `tests/Feature/Integrations` (`NavigationAccessTest`, `AppPageTest` and others) came from the same cause.

**Fix.** The base `TestCase::defineEnvironment()` extends the `ModuleDiscovery` binding to read `tests/Fixtures/Vendor`, a Composer install with no packages. It keeps the same `bootstrap/cache/atrium-modules.php` cache path. `extend()` survives the provider's `singleton()`, so this applies from the first boot. Suite tests start with no installed package again, as `IntegrationFixture`'s docblock says (now reworded). A test still reports packages with `IntegrationFixture::installed()` or adds them with `Atrium::module()`. Keen's provider stays loaded (D-003), and its route, migrations and history rule are tested as before. There is no `class_exists()` and no other runtime guard (AC 13), and no test assertion changed.

**Also found.** `McpServerRouteTest::test_the_local_server_is_off_outside_local` failed with or without the fix, and also when run alone. The cause was outside the code: `vendor/orchestra/testbench-core/laravel/.env` (`APP_ENV=local`) was left in this worktree by an interrupted Testbench CLI run, so `env('APP_ENV') === 'local'` turned on `atrium.mcp.local.enabled`. The main checkout's skeleton has no `.env`. I removed that stale, uncommitted vendor file. No code changed for it.

**Tests.** `composer test` passes: Pint, PHPStan, 100% type coverage, and Pest (2012 tests: 2011 passed, 1 skipped).

**Files.** `tests/TestCase.php`, `tests/Fixtures/Vendor/composer/installed.json` (new), `tests/Fixtures/Integrations/IntegrationFixture.php` (docblock only), and this note.

**Deviations.** None.
