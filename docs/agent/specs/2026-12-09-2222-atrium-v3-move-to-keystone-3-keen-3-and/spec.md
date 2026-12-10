# Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Goal

Build Atrium on Keystone 3.0 so it can be released as **v3.0.0** with the rest of the suite (issue #24). Atrium calls none of the APIs Keystone 3 removed. The work is the constraints, one signature break, one test that imports removed classes, Atrium's own history rule registered with Keen (D-002), a Cortex switch (D-001), and the docs.

## Acceptance criteria

### Dependencies

1. `composer.json` requires `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0` (D-002). `refactor-circus/cortex` appears in neither `require` nor `require-dev`. `require` is exactly PHP, Laravel, `laravel/mcp`, `laravel/passport`, Keystone and Keen; the ArchTest (`atrium requires only keystone and keen among the suite packages`) and `NoPackageCodeTest`'s requirement list say so.
2. `extra.branch-alias.dev-main` is `3.0.x-dev`.

### Code

3. `RefactorCircus\Atrium\Support\ServiceProvider::loadApiRoutesFrom()` has Keystone 3's signature, `(string|Closure $routes, ?Package $package = null): void`, and passes `$package` to the parent inside the `ForceJsonResponse` group. `ConfiguredPathTest`, `RoutesApiTest` and `AuthApiTest` pass with no edit to their assertions.
4. `tests/Feature/HistoryRemovedTest.php` imports nothing from `RefactorCircus\Keystone\Audit`. It still asserts that `/atrium/history/billing` resolves to `atrium.app`, that `atrium.history.show` does not exist, that the history controller, provider, views and audit components are absent, and that `Plugin` has no `historyNavItem()`.
5. This command prints nothing in the worktree: `grep -rnE 'Keystone\\(Audit|Cortex)\\|UnauditedActionEvent|HistoryController::|ListHistory|withoutHistory|loadHistoryRoutes|->registerCortex\(|authorizeHistory\(\$|->audits\(' src config workbench routes resources README.md UPGRADE.md tests`.
6. `config/atrium.php` keeps its `audit` section. Its banner says that Keen records Atrium's dashboard changes and serves Atrium's history (`GET {atrium.routes.prefix}/history`, `list-atrium-history-tool`) behind `atrium.audit.view` (D-002), and that `enabled` false also hides them.
7. Nothing under `ui/` or `dist/` changes; `ATRIUM_SHARED_API` and `Atrium::API_VERSION` keep their values, so modules built against Atrium 2.1 keep loading. `openapi.json` is unchanged.

### Cortex switch (D-001)

8. `config/atrium.php` has a `cortex` section after `audit`: `'enabled' => filter_var(env('ATRIUM_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN)`. Its banner says Cortex 3 offers Atrium's MCP server to its agents while this is on, and names the dashboard-writing tools they can reach: `atrium-dashboards-store`, `-update`, `-destroy`, `-layout`, `-clone`, `atrium-dashboards-shares-store`, `-update` and `-destroy`. `ConfigTest` asserts the default is `true`, that `ATRIUM_CORTEX_ENABLED=false` turns it off, and `ConfigShape::assertFollowsSuitePattern('atrium', ...)` still passes.

### History permission (D-002)

9. `AtriumAbilities` gains `AUDIT_VIEW = 'atrium.audit.view'`, with a description, granted by default to `admin`, and defined in Keystone's `Abilities` with the others. `PermissionsTest` asserts the three abilities and their `grantTo`.
10. `AtriumServiceProvider::boot()` registers `Keen::authorizeHistory('atrium', $rule)`. The rule refuses a guest; for the whole history (null subject) it allows a user with `atrium.audit.view`, asked like Atrium's other abilities (the bound `Permissions`, then the Gate; every signed-in user while `atrium.authorization.enabled` is off, as for Atrium's other abilities); for a model it asks that model's `view` policy; for a class-string it asks `viewAny`. A feature test covers each case through Keen's `GET atrium/api/history` route (`atrium.history.index`): guest 401, user without the ability 403, user with it 200, one dashboard's history allowed to its owner and refused to a stranger.
11. `RefactorCircus\Keen` is used only in `AtriumServiceProvider`. The ArchTest's "uses no suite package's code" rule keeps Keen forbidden everywhere else, and `NoPackageCodeTest` exempts that one file only.
12. `Testing\Parity::EXCLUDED` and the workbench OpenAPI document's exclusions list `atrium.history.index` (Keen's route and tool); the parity test passes with Keen loaded.

### Tests with Keen (D-003)

13. The base `TestCase` loads `RefactorCircus\Keen\KeenServiceProvider`. Tests that count queries or writes (`DashboardApiTest`'s write listener, `SharingMigrationTest`'s statement listener) set `atrium.audit.enabled` to false. No `class_exists()` or other runtime guard names Keen.

### Release docs

14. `CHANGELOG.md` "Unreleased" starts with "To be released as v3.0.0" and has:
    - **Breaking:** requires Keystone `^3.0` and Keen `^3.0` (an app upgrades its suite packages together); Atrium's history needs `atrium.audit.view` (or the record's `view`/`viewAny`); a `routes.middleware` that is not a list of strings now falls back to `api`, `auth:api`, dropping `Authorize`.
    - **Added:** the `cortex` section (`ATRIUM_CORTEX_ENABLED`) and the `atrium.audit.view` ability.
    - **Changed:** Keen serves Atrium's history route and MCP tool; Cortex offers Atrium's MCP server to its agents while `atrium.cortex.enabled` is on.
15. A new `UPGRADE.md` has "Upgrading to 3.0 from 2.x" for Atrium's users: require `refactor-circus/atrium:^3.0` (it brings Keystone 3 and Keen 3) and run Keen's migrations; grant `atrium.audit.view` (with Guardian, `php artisan guardian:sync-permissions` then grant it); history served by Keen (route, tool, `keen.history` config, `atrium.audit.enabled`, keep `Authorize` in `atrium.routes.middleware`); Cortex offering and `ATRIUM_CORTEX_ENABLED`; `routes.middleware` must be a list; front-end modules need no rebuild. `DocsTest` asserts the heading and names `atrium.audit.view`, `list-atrium-history-tool` and `ATRIUM_CORTEX_ENABLED`.
16. `README.md` and the Boost skill say Atrium requires Keystone and Keen among the suite packages (the "requires only Keystone" lines), point upgraders to `UPGRADE.md`, and describe the history permission, Keen's route/tool and the Cortex switch in "MCP server", "The API" and "Permissions". Existing `DocsTest` assertions stay green.

### Done

17. `composer test` (Pint, PHPStan, type coverage, Pest) passes in the worktree installed on the Keystone 3 and Keen 3 builds.

## Design

- `src/Support/ServiceProvider.php`: import `RefactorCircus\Keystone\Packages\Package`, widen the signature, call `parent::loadApiRoutesFrom($routes, $package)`.
- `HistoryRemovedTest`: drop the anonymous `AuditTrail` binding; registering `billing` and matching the route is enough.
- `AtriumServiceProvider::boot()`, after `AtriumAbilities::define()`: `Keen::authorizeHistory('atrium', fn (?Authenticatable $user, Model|string|null $subject): bool => ...)`. The whole-history branch reuses the ability check `Policy::managesGlobal()` uses (bound `Permissions` via `allowsAbility()`, then the Gate) and honours `Authorization::enabled()`; the record branches call `Authorization::allows($user, 'view', $subject)` / `'viewAny'`. Keep the closure body in `Support\Authorization` (for example `AtriumHistory::allows()`) so the provider holds the only Keen reference.
- `config/atrium.php`: `cortex` section after `audit`, banner per architecture/configuration.
- Tests: `TestCase::getPackageProviders()` adds `KeenServiceProvider` (after Atrium's or before, whichever Keen's README asks); Keen's migrations run with the test database.

## Addendum (2026-12-09, D-001, D-002, D-003)

- D-001 adds the `cortex` config section (AC 8).
- D-002 makes Keen a hard requirement and gives Atrium its own history rule and the `atrium.audit.view` ability (AC 1, 9–12, 14–16). This reverses the earlier "no Keen in `require`" decision in shape.md.
- D-003 loads Keen in every test and turns auditing off only where counts matter (AC 13).

## Out of scope

- Requiring Cortex, or a Cortex PHP test.
- A config key for the history ability (it is fixed as `atrium.audit.view`).
- Rebuilding `dist/`, bumping the SDK, `ATRIUM_SHARED_API` or `API_VERSION`; README SDK references stay `#v2.1.0` until the tag exists.
- Keen's Atrium module (history pages, `keen.history` section): Keen owns it.

## Risks and open questions

- Installs only against the unmerged Keystone 3 worktree; Keystone #21 must be tagged before release.
- Installs only against the unmerged Keen 3 worktree too; Keen #15 must be tagged before Atrium.
- Cortex 3 offers Atrium's MCP server (dashboard write tools included) to agents by default (D-001 keeps it on, behind a named switch).
