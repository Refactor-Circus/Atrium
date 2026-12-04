# Build: Atrium v3: Nuxt front end, MCP parity, dashboard sharing

## Group 2

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g2`, commit dc58d83.

Files:
- `composer.json`: `laravel/mcp` `^1.3` and `laravel/passport` `^13.12` in `require`. `php-http/discovery` (pulled in by Passport) is listed in `allow-plugins` as `false`; guzzlehttp/psr7, which laravel/framework requires, provides the PSR-17 implementation. `composer.lock` is gitignored, so it is not committed.
- `config/atrium.php`:
  - new `mcp` section (`enabled` from `ATRIUM_MCP_ENABLED`, coerced with `filter_var(..., FILTER_VALIDATE_BOOLEAN)`, default false; `path` `mcp/atrium`; `middleware` `['auth:api', Authorize::class]`);
  - new `abilities` section (`manage_global_dashboards` => `manageAtriumGlobalDashboards`);
  - new `audiences` section (`types` => `['user' => null]`, `resolver` => `UserAudienceResolver::class`);
  - `tables.dashboard_shares` => `atrium_dashboard_shares`.
  - Each section has its banner, and the Policies banner now describes share and global visibility.
- `tests/Feature/ConfigTest.php`: covers the defaults, the boolean coercion of `ATRIUM_MCP_ENABLED` (a dataset of env strings), the banners, and the `dashboard_shares` table default.
- Outside the group's list:
  - `src/Support/Tables.php`: `dashboard_shares` added to `DEFAULTS`. `TablesTest` requires the config's `tables` to equal `DEFAULTS`, and a published config without the key still needs the default.
  - `phpstan.neon.dist`: `configDirectories` now includes the package's `config/`, as Guardian's does. Otherwise Larastan flags the `env()` call there.
  - `tests/Feature/Integrations/NoPackageCodeTest.php`: the allowed `require` list now includes `laravel/mcp` and `laravel/passport` (D-002, D-008).

Notes for later groups:
- `atrium.audiences.types.user` is `null`, which means the model of the default guard's auth provider. Group 5's `UserAudienceResolver`/`Audiences` resolves the null, and throws a clear error for a non-Eloquent provider (AC 16). The config references `RefactorCircus\Atrium\Domains\Dashboard\Support\UserAudienceResolver`, which group 5 creates. Until then PHPStan reports `class.notFound` on `config/atrium.php`.
- `tests/Modes/RenamedTables/RenamedTablesTest.php` ("migrates every table under its configured name") checks every `Tables::DEFAULTS` key. It fails until group 5's v3 migration creates the `dashboard_shares` table.
- Group 5 adds `DashboardShareModel`. The ArchTest rule "every model has a policy in the config" reads `config/atrium.php` `policies`, so that group needs a `policies` entry there or a decision on it.

Tests: `ConfigTest`, `TablesTest` and `NoPackageCodeTest` pass, and Pint passes on the changed files. The whole suite was not run (the gate runs it).

Deviations: none from the standards.

Open: the `atrium.routes.middleware` default stays `['web', 'auth', Authorize::class]` until a decision is made. The spec's literal `['auth:api']` would drop the `viewAtrium` gate (`Authorize`) and `SubstituteBindings` from every API route. That is returned as a decision, so task 2.1 stays open for that one item.

## Group 1 (salvaged)

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g1`, commit 2e1ac9c.

What I found: the build agent stopped with its work uncommitted. There was no index lock and no merge or rebase in progress. The worktree had:
- the Nuxt scaffold;
- the browser test, its harness and global setup;
- three fixture modules (`spike` and `companion` built against the v3 SDK, `legacy` built for shared API 1.0), with their built `dist/` committed as artifacts;
- the `ATRIUM_SHARED_API` bump to `2.0`;
- `nuxt`, `@pinia/nuxt` and `playwright` added to `ui/app/package.json`, with the lockfile updated to match.

A Nuxt build from 12:24 sat in `ui/app/.nuxt/dist/client`. Its `build.json` has `shared_api` `2.0` and all eight shared specifiers as their own entries.

What I committed (only group 1 paths):
- `ui/app/nuxt.config.ts`:
  - SPA (`ssr: false`), with `@nuxt/ui` and `@pinia/nuxt`;
  - `app.baseURL`/`buildAssetsDir`/`cdnURL` defaults, overridden at runtime by the page's `window.__NUXT__.config.app`;
  - `experimental.appManifest` and `entryImportMap` off;
  - a client-only `vite:extendConfig` hook that adds the eight `src/shared/*.ts` files (already in the tree from v2) as rollup inputs with `preserveEntrySignatures: 'exports-only'`, dedupes the shared libraries, and writes `build.json` from `writeBundle`.
  - I removed a debugging switch the agent left behind (`process.env.SPIKE_NO_DEDUPE`), so dedupe is always on.
- `ui/app/app/app.vue` (`<UApp><NuxtPage/></UApp>`), `ui/app/app/pages/index.vue` (a placeholder `index` route), and `ui/app/app/plugins/atrium.client.ts`. The plugin sets up i18n, `setAtriumApp(nuxtApp.vueApp, useRouter())`, icons and locale, then awaits `installAtriumModules` and adds the integration guard. All of this runs before Nuxt's first navigation (`app:created`). It also attaches `watchFieldRows` to `#__nuxt` once the app mounts.
- `ui/app/test/browser/{spike.test.ts,harness.ts,global-setup.ts}` and `ui/app/vitest.browser.config.ts`:
  - Vitest in the node environment drives Chromium through Playwright, against a page laid out as the Blade page.
  - The page's assets are under a versioned asset route, and the harness refuses 1.x modules by major, as `ModuleRegistry` does.
  - It asserts route, widget and extension registration, and that `vue`, the app, the router, Pinia, the module's store and the shell store are the same instances.
  - It covers a deep link under a custom `client_path`, with `baseURL`/`cdnURL` read from `window.__NUXT__`, and checks that every script loads from the asset route.
- `ui/app/test/fixtures/modules/**`: the fixture sources, their committed builds, and `build.mjs` to rebuild `spike` and `companion`. I deleted the stray `auto-imports.d.ts`/`components.d.ts` the module preset left in `spike/`.
- `ui/app/package.json`, `ui/pnpm-lock.yaml` and `ui/sdk/vite/shared.mjs` (`ATRIUM_SHARED_API = '2.0'`, with a D-009 note).

What is left:
- 1.3 and 1.4 are not ticked. I did not run the browser test or `vendor/bin/pest`, as instructed, and nothing in the tree shows whether the agent's last run passed. The retry must run `pnpm -C ui/app test` (the browser test) and `vendor/bin/pest`. If instance sharing fails, it stops with `needs-decision` (1.3).
- The build outputs `ui/app/.nuxt/` and `ui/app/.output/` are untracked and not gitignored. I did not commit them. Adding them to `.gitignore` is outside this group's files; group 3 should do it.
- The `test` script in `ui/app/package.json` runs `playwright install chromium` before Vitest. Group 3 wires it into `composer test:ui`.
- `ui/app/vite.config.ts` and `src/main.ts` are still there. Removing them and porting the pages is group 3's work.

## Group 1

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g1`, commit 6dfc938 (an empty commit on top of the salvaged 2e1ac9c, which holds all the code).

Files: none changed in the retry. The salvaged commit 2e1ac9c covers 1.1 and 1.2 in full (listed in "Group 1 (salvaged)" above).

Tests:
- I ran the browser spike test (`vitest run -c vitest.browser.config.ts` in `ui/app`). Its global setup did a fresh `nuxt build`. 1 file and 6 tests passed in 5.15s:
  - `build.json` has `shared_api` `2.0` and the eight shared entries;
  - the 1.x `legacy` fixture is refused while `spike` and `companion` load;
  - the route, widget and screen extension are registered;
  - `vue`, the app, the router, Pinia, the module's store, the shell store and `atriumApp()` are the app's own instances;
  - every asset answers 200 from the asset route;
  - a deep link under `/admin/console` uses `baseURL` and `cdnURL` read at runtime from `window.__NUXT__`.
- 1.3: instance sharing passes, so nothing stops and there is no fallback to Vite or to Nuxt layers.
- 1.4: `vendor/bin/pest` was not run, as instructed; the gate runs it. Group 1 changes no PHP.
- `pnpm` is not on the runner's PATH, so I ran `ui/app/node_modules/.bin/vitest` directly. Chromium was already installed for Playwright.

Deviations: none.

Notes for group 3: the build warns that `@unhead/vue` is imported directly in `ui/sdk/src/components/AtriumDashboardPage.vue` and `AtriumIntegrationUnavailable.vue` (Nuxt prefers `#imports`). The warning is harmless, because the SDK must stay Nuxt-free. `ui/app/.nuxt/` and `ui/app/.output/` still need a `.gitignore` entry.

## Groups 3 and 5 (salvaged by hand, run wf_10271990-d70)

Both build agents ran out of turns (80) before finishing and returned no result, so the workflow skipped its own salvage. Their uncommitted work was committed as found, untested, on `--g3` (34 files: v2 pages, layouts and App.vue moved into Nuxt's `app/`, new fixture modules `boot`, `broken`, `dormant`, `tests/Fixtures/v2-entry`) and `--g5` (40 files: `ResolvesAudiences` contract, share enums, events, exceptions, `DashboardShareModel`, support and service classes, tests under `tests/Feature/Dashboard`). The next build of each group continues from that commit: check what is there, finish the open tasks, and make the tests pass.

Run wf_3ad49530-a0a: both agents again stopped at the 80-turn cap (set by the agent definition, not the run args); work committed again on --g3 and --g5.

## Group 3

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g3`, commit 3d72733, on top of the two salvaged commits (b04f64f, 097d62a). I checked those and kept them: the v2 pages, layouts and `App.vue` in Nuxt's `app/`, the boot/broken/dormant fixture modules, the browser tests `boot.test.ts` (boot order and skip behaviour) and `shell.test.ts` (route-name snapshot and v2 data-testids), `BuildManifestTest`, and the v2 entry fixture.

Files:
- `ui/scripts/dist.mjs` (new): `pnpm -C ui build` runs `nuxt build`, then copies `.nuxt/dist/client` to `dist/` and the class list to `ui/sdk/css/core-classes.css`. `--check` (`pnpm -C ui dist:check`) does a fresh build and copies it to a temp folder. It then fails on:
  - any file-name or content difference with `dist/` or `core-classes.css`;
  - a `build.json` hash that does not match its sources (D-085), a missing listed file, or a name that is not content-hashed;
  - an entry script whose gzip size is over 1.5x the v2.0.0 entry's (D-013).
- `ui/package.json`: `test` now ends with `pnpm dist:check`, so `composer test:ui` runs the dist diff, the hash check and the size gate after Vitest, which includes the browser tests. `composer.json` itself is unchanged. `dev` now watches only the workbench, because the Nuxt app has no watch build.
- `ui/app/package.json`: `build` runs `node ../scripts/dist.mjs`, `typecheck` runs `nuxt prepare && vue-tsc -b --noEmit`, and `test:fixtures` builds all five v3 fixtures. The dead `build:nuxt` and `watch` scripts are removed.
- `ui/app/nuxt.config.ts`: type fixes so the typecheck passes (the read-only Vite config in `vite:extendConfig` is cast to `UserConfig`, and the theme colours are cast).
- `ui/app/app/layouts/default.vue`: imports `useRoute` (vue-router) and `useHead` (@unhead/vue) explicitly, so the SDK suites that mount it type-check without Nuxt's generated types.
- `dist/**` rebuilt from the Nuxt build (`_nuxt/…` files, `build.json` with `shared_api` `2.0`). The v2 `chunks/`, `shared/`, `assets/` and `.vite/` folders are gone. `ui/sdk/css/core-classes.css` and `ui/workbench/dist/atrium/build.json` were rebuilt too.
- `tests/Feature/Frontend/BuildManifestTest.php`: adds the baseline-fixture integrity check and the gzip entry-size gate (1.5x).
- Outside the group's list, needed for AC 7 and the gates:
  - `ui/sdk/test/{theme-bridge,search-shell,nuxt-ui-guard,field-row,integration-routing,section-panel}.test.ts` now point at `ui/app/app/…` (layouts `default.vue`/`public.vue`, `utils/integration-guard.ts`, `assets/atrium.css`) instead of the removed `ui/app/src/…`;
  - `ui/sdk/tsconfig.json` drops the deleted `../app/types`;
  - `tests/Feature/Frontend/BuildFreshnessTest.php` expects `shared_api` `2.0` (D-009).

Tests:
- The Nuxt app typecheck (`vue-tsc -b`) and the SDK typecheck both pass.
- `node ui/scripts/dist.mjs --check` passed after a rebuild: a fresh build matches `dist/` byte for byte. The entry is 11141 bytes gzipped, against a 14646-byte budget.
- Pint passes on the changed PHP tests.
- As instructed, I did not run Vitest (SDK or browser), `composer test:ui` or `vendor/bin/pest`; the gate runs them.

Deviations: none from the standards.

Notes for later groups:
- Group 4: the asset paths in `build.json` are `_nuxt/<hash>.js`, served from `dist/_nuxt/` under `atrium.assets`. Blade's `window.__NUXT__.config.app` should set `buildAssetsDir` to `/_nuxt/` and `cdnURL` to the asset route's versioned URL, as `ui/app/test/browser/harness.ts` does. `PageTest` still asserts `<div id="atrium">`.
- Building the workbench with Vite from outside `ui/workbench` writes its `build.json` to the working directory, because the preset's root is `process.cwd()`. Run it from the workbench folder (`pnpm -C ui build` does).

Retry check: the previous run finished every task and wrote this section, but ended before it returned a result. This retry changed no files. I rebuilt `dist/` (`node ui/scripts/dist.mjs`) and the workbench module (from `ui/workbench`), and both match the committed output byte for byte. The entry is 11141 bytes gzipped, against a 14646-byte budget. The fixture folder is `tests/Fixtures/v2-entry`, which follows the repo's existing `tests/Fixtures`; the task list writes it as `tests/fixtures/v2-entry`.

## Group 5

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g5`. It builds on two salvaged commits from runs that stopped (22d4c3d, f52e3e6). I checked them, kept them, and finished the group in the commit that follows them.

Files:
- `database/migrations/2026_12_03_000000_atrium_v3_dashboard_sharing.php`. The steps run in the AC 14 order:
  - Create the `dashboard_shares` table: `uuid`, `dashboard_id` FK with cascade, `audience_type`/`audience_id` as strings, `permission`, a required `label`, timestamps, the unique `(dashboard_id, audience_type, audience_id)` and an `(audience_type, audience_id)` index.
  - Add `is_global` (default false) and a backfilled, unique dashboard `uuid`.
  - In one transaction, delete the placements and then the dashboards that are shared or ownerless. The count goes to `$output` or the console.
  - Drop `is_shared` and `slug`.
  - `down()` restores `is_shared` (default false) and a nullable `slug`, and drops the shares table, `is_global` and `uuid`.
  - The dashboard `uuid` stays nullable. Making it required with `->change()` rebuilds the table on SQLite, and the rebuild cascades into and deletes the placements (I tried it and the tests caught it). The model always generates a uuid.
- `src/Contracts/ResolvesAudiences.php`.
- Dashboard domain:
  - `Models/DashboardShareModel`: morph alias `atrium.dashboard_share`, `forAudiences` scope, `reaches()`.
  - `Models/DashboardModel`: `uuid` via `HasUuids` on `uniqueIds()`, `is_global`, `shares()`, and `visibleTo` (owner, global, or shared with the user's audiences).
  - `Enums/SharePermission` (`view`, `edit`, `strongest()`) and `Enums/DashboardPermission` (`owner`, `edit`, `view`, for the payload).
  - `Support/UserAudienceResolver`, `Support/AudienceTypes`, and the scoped `Services/Audiences`.
  - `Services/DashboardManager`: `visible`, `findVisible`, `current` (three tiers), `permission`, and `abilities` with `share` and `clone`.
  - `Policies/Policy`: `sharedPermission`, and `managesGlobal`, which denies when the ability is undefined.
  - `Policies/DashboardPolicy`: `view`, `update` (edit through a share), owner-or-manager `delete` and `share`, `clone` and `manageGlobal`.
  - `Policies/DashboardSharePolicy`, which defers to `share` on the dashboard.
  - Ten `DashboardShare{Hook}Event` classes.
  - `Resources/DashboardResource` and its `schema()`: `uuid`, `is_global`, `owned`, `permission`.
  - `Data/CreateDashboardData` and `Data/UpdateDashboardData`, with `is_global`.
  - `Actions/CreateDashboardAction`: a global dashboard has no owner.
  - `Actions/UpdateDashboardAction`: making a dashboard global, in one transaction, sets owner null, deletes its shares one by one so their events fire, and clears `is_default`. Making it personal sets owner = actor. `is_default` on a global dashboard is a field-keyed 422.
  - `DashboardServiceProvider`:
    - binds `ResolvesAudiences` from `atrium.audiences.resolver` and `Audiences` as `scoped`;
    - registers the morph map;
    - binds `{dashboard:uuid}` through `findVisible`, so an unseen dashboard is a 404;
    - deletes an audience's shares when the audience model is deleted.
  - `routes.php`: `{dashboard:uuid}`.
  - `Http/Requests/*`: storing or toggling `is_global` also needs `manageGlobal`.
- This run:
  - `Policies/DashboardPolicy`: `clone()` called `$this->view(...)`, which broke the ArchTest one-view rule (D-079). It now shares a private `sees()` with `view()`.
  - `Exceptions/InvalidAudienceException` is now `final` on `AtriumException` (status 500), per `atrium/domains`.
- Tests: `tests/Feature/Dashboard/{SharingMigration,Audiences,Visibility,GlobalDashboard,DashboardPayload,DefaultDashboard,ShareModel,UuidBinding}Test.php`, `tests/Fixtures/Team.php` and `TeamAudienceResolver.php`. I also updated `PolicyTest`, `EventsTest`, `DashboardPersistenceTest`, `WidgetRegistryTest`, `Api/DashboardApiTest`, `Api/DashboardLayoutApiTest`, `Api/WidgetApiTest` and `Api/AuthApiTest`.
- Outside the group's list (all needed by this group's change):
  - `config/atrium.php`: a `policies` entry `DashboardShareModel => DashboardSharePolicy`, for the ArchTest every-model-has-a-policy rule (group 2's note).
  - `src/Domains/Dashboard/Exceptions/InvalidAudienceException.php`.
  - `tests/Feature/Api/RoutesApiTest.php`: the binding fields are now `uuid`.
  - `tests/Feature/PlacementUuidMigrationTest.php` and `tests/Modes/RenamedTables/RenamedTablesTest.php`: they roll the v3 migration back before testing the v2 one. RenamedTables also covers the v3 migration on renamed tables.
  - `workbench/database/seeders/DatabaseSeeder.php`: the shared demo dashboard is now global.

Audience cleanup (AC 14): deleting an audience model deletes its shares through an `eloquent.deleted: *` listener, not a prune command. Shares go one by one, so their events fire. A soft delete keeps the shares until the force delete. The reason is in the provider's docblock. The README section on this belongs to group 10.

Tests:
- These passed in targeted runs:
  - `tests/Feature/Dashboard`: 59 tests.
  - The other owned test files, with `PlacementUuidMigrationTest` and `RoutesApiTest`: 117 tests.
  - `tests/Modes` and `tests/ArchTest.php`.
- `composer analyse` (PHPStan), `composer lint:check` (Pint) and `composer test:types` (100%) pass.
- The full suite was not run (the gate runs it).
- Known red outside this group: `tests/Feature/OpenApiTest.php` (7 cases). `openapi.json` and `schema.d.ts` still carry `slug` and lack `is_global`/`owned`/`permission`. Group 9 regenerates them (AC 13).

Deviations: none beyond the D-006 uuid binding, which group 10 records in `standards-feedback.md`.

Retry run:
- I checked the earlier commits against AC 14 to 22. Tasks 5.1 and 5.2 were complete.
- `tests/Feature/Api/ContractFixturesTest.php` failed: `test_the_default_dashboard_matches_its_fixture`. The fixture still held the v2 payload (`slug`, no `is_global`/`owned`/`permission`, no `share`/`clone` abilities).
- I regenerated only `ui/sdk/test/fixtures/dashboard.json` with `UPDATE_FIXTURES=1`. This file is outside the group's list, and no group lists it. The new payload is required by AC 20 and D-006.
- Tests now passing, in targeted runs:
  - `tests/Feature/Dashboard`: 59 tests.
  - `PolicyTest`, `EventsTest`, `DashboardPersistenceTest`, `WidgetRegistryTest`, `tests/Feature/Api/*`, `PlacementUuidMigrationTest` and `ArchTest`: 231 tests, including all 14 `ContractFixturesTest` cases.
- For group 9:
  - `ui/sdk/test/fixtures.test-d.ts` type-checks this fixture against `AtriumDashboardResponse`. It fails until the SDK types gain `uuid`/`is_global`/`owned`/`permission` and drop `slug`.
  - `ui/sdk/test/dashboard.test.ts` still addresses dashboards by `slug` (`/dashboards/overview`, `current.value?.slug`).
  - Neither file is in any group's list. Group 9 has to update them alongside `schema.d.ts`, or `composer test:ui` stays red.

## Wave 1 integration (groups 3 and 5)

Merged `--g3`, then `--g5`, with `--no-ff`. The only conflict was this file: both sections are kept. Group 3's build section and its task ticks had been written into the job worktree rather than its own, so they were carried over by hand.

Fixes, so `composer test:unit` passes (1642 passed, 1 skipped):
- `openapi.json` regenerated (`composer openapi:export`) and `ui/sdk/src/client/schema.d.ts` regenerated from it (`generate:client`). Group 5's payload (`uuid`, `is_global`, `owned`, `permission`, no `slug`) left them stale: 7 `OpenApiTest` cases. Group 9 still owns the rest of AC 13; it regenerates both again after its own changes.
- `dist/build.json` rebuilt (`pnpm -C ui build`): the new `schema.d.ts` is one of its hashed sources. Only the hash changed; the `_nuxt/` files are byte-identical.
- `tests/Fixtures/Frontend/billing/dist/atrium/build.json`: `shared_api` `1.0` → `2.0`. Group 3's build ships shared API 2.0 (D-009), so the page refused the fixture as another major (2 `PageTest` cases). The `legacy` fixture (0.9) still covers the refusal.

Notes:
- `ui/sdk/test/fixtures.test-d.ts` and `ui/sdk/test/dashboard.test.ts` (group 5's note above) are still for group 9; `composer test:ui` was not run.
- `vendor/bin/testbench` removes `vendor/orchestra/testbench-core/laravel/vendor` when it exits, which breaks `SearchTest`'s process-driver case. After `composer openapi:export`, recreate that symlink to `vendor/` before running Pest.

## Group 7

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g7`, commit cbceb66.

Files:
- `src/Domains/Widgets/Data/WidgetDefinition.php`:
  - `settings(array $rules)` and `defaults(array $defaults)`, held in the read-only properties `$settings` and `$defaults`, as the other setters do.
  - `settingsFor(array $stored)`: `array_replace($defaults, $stored)`.
  - `validateSettings(array $stored, string $attribute = 'settings')`: validates the merged settings against the rules. It throws a `ValidationException` keyed `{attribute}.{key}`, and does nothing when there are no rules (v2 behaviour).
  - `resolveData()` now passes `settingsFor($settings)` to the resolver. So the widget data gets the defaults without changing `PlacementResolver`, and a caller that already merged gets the same result.
- `src/Domains/Widgets/Http/Resources/WidgetDefinitionResource.php`: `defaults` is always an object (`(object) $defaults`, so `{}` when empty). `settings` is `[{key, required}]`, where `required` is true only for a plain `required` rule (`required_if` and the like do not count). Both fields are in `schema()`.
- `src/Domains/Dashboard/Resources/DashboardWidgetResource.php`: `settings` is `settingsFor(stored)` for an installed widget, and the stored settings for an orphaned one. The docblock and the `schema()` description say so.
- `src/Domains/Dashboard/Actions/SaveDashboardLayoutAction.php`:
  - It takes `WidgetRegistry` through the constructor.
  - `guardSettings()` runs inside the transaction, after the version claim and before any write. It checks every placement of an installed widget. A placement the dashboard already has is checked against the widget it was made for.
  - It collects every failure under `widgets.{i}.settings.{key}`, where `i` is the placement's key in `$data->widgets`, and throws one 422.
  - Placements of uninstalled widgets are skipped (D-007).
  - Settings are stored as given (D-004).
- `src/Domains/Dashboard/Data/WidgetPlacementData.php`: docblock only. The rules stay structural, as the spec says.
- Tests:
  - `tests/Feature/Widgets/WidgetSettingsTest.php`, at the definition and the action. It covers:
    - the definition API;
    - the merge;
    - the `required` flag;
    - the attribute-keyed errors;
    - the resolver getting merged settings;
    - every installed placement checked, with all errors at once;
    - unchanged old placements failing new rules, with nothing written, no version move and no finished event;
    - the existing widget used for a kept placement;
    - non-list keys;
    - uninstalled placements unchecked;
    - stored JSON without defaults;
    - a later default change reaching a placement.
  - `tests/Feature/Api/WidgetSettingsApiTest.php`, over HTTP. It covers:
    - the catalogue's `defaults` (`{}` raw) and `settings`;
    - both `schema()`s;
    - the 422 keyed by the submitted index when an earlier placement is dropped;
    - the merged settings and data in the layout response.
- Outside the group's list (needed by AC 24/25):
  - `src/Domains/Dashboard/Http/Requests/SaveDashboardLayoutRequest.php`: `placements()` no longer runs `array_values` after dropping the widgets the user may not place. Without this, `widgets.{i}` would count the filtered list rather than the payload the client sent. The action already used `array_values` for `sort`.
  - `tests/Feature/Api/WidgetApiTest.php` (exact catalogue JSON) and `tests/Feature/Api/ContractFixturesTest.php` (the cortex integration fixture assertion): both gain `defaults` and `settings`.
  - `ui/sdk/test/fixtures/integrations/{impex,polycart,roster,showroom}.json`: each widget gains `"defaults": {}` and `"settings": []`, placed after `min_size`, as `IntegrationFixture` writes them. These were edited by hand, because running `UPDATE_FIXTURES=1 vendor/bin/pest tests/Feature/Integrations` was not permitted in this run.

Tests: Pint passes on the changed PHP, and `composer analyse` (PHPStan) passes. As instructed, Pest was not run; the gate runs it.

Known red until group 9: `tests/Feature/OpenApiTest.php` ("matches a fresh workbench:openapi export"). `openapi.json` and `schema.d.ts` do not have the new catalogue fields or the new `settings` description yet. Group 9 regenerates both (AC 13).

For group 9:
- The SDK's widget-definition type needs `defaults: Record<string, unknown>` and `settings: { key: string; required: boolean }[]`.
- `ui/sdk/test/fixtures.test-d.ts` may type-check the integration fixtures above against it.

Deviations: none from the standards.

## Group 6

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g6`, commit 22ebfed (the build). The retry made no code changes: its run of the four group test files passed (68 tests, 238 assertions), and it recorded the ticks and this section here. The g6 commit also has a copy of this section in the spec folder.

Files (all in `src/Domains/Dashboard/`):
- `Actions/ShareDashboardAction`: upserts the share for the `(dashboard, audience)` pair, setting both `permission` and `label` (D-014). The returned share's `wasRecentlyCreated` tells the request whether to answer 201 or 200. Its domain guards throw field-keyed `ValidationException`s inside the transaction:
  - `dashboard` for a global dashboard;
  - `audience_type` for an alias that is not declared (a backstop for trusted callers);
  - `audience_id` when no audience model has that key, including a non-numeric key for an integer-keyed model;
  - `audience_id` when the audience is the dashboard's owner, compared by alias and key rather than morph class.
- `Actions/UpdateDashboardShareAction`: a partial update of `permission` and `label` on one share.
- `Actions/UnshareDashboardAction`: deletes one share.
- `Actions/CloneDashboardAction`: in one transaction, creates the copy owned by the actor, with `is_global` and `is_default` false, `version` 1 and new uuids, then copies every placement with its settings, uninstalled widgets included. Shares are not copied. The default name is `"{name} (copy)"`: the source name is cut so the whole name fits `CloneDashboardData::NAME_MAX_LENGTH`, and the suffix is kept. With no actor, it throws a 422 keyed `dashboard`.
- `Data/ShareDashboardData`, `Data/UpdateDashboardShareData` (`sometimes|required`, `Missing` for omitted fields) and `Data/CloneDashboardData` (optional `name`, max 255).
- `Resources/DashboardShareResource`: `uuid`, `audience_type`, `audience_id`, `label` and `permission`, with a `schema()`.
- `Http/Controllers/DashboardShareController` (`index`, `store`, `update`, `destroy`) and `DashboardCloneController` (`store`). Each method only returns `$request->persist()`.
- `Http/Requests/Shares/` (Index, Store, Update and Delete requests, through `DashboardSharePolicy`, plus `Concerns/ResolvesRouteShare`, which finds `{share:uuid}` among the bound dashboard's shares or returns a 404) and `Http/Requests/CloneDashboardRequest` (authorizes `clone`, 201 with `DashboardManager::resource()`).
- `routes.php` adds five routes on `{dashboard:uuid}`:
  - `dashboards.clone`;
  - `dashboards.shares.index` and `.store`;
  - `.update` and `.destroy` on `{share:uuid}`, with `scopeBindings()`.

Outside the group's list, needed by this group's change:
- Eight action events in `src/Domains/Dashboard/Events/` (AC 22): Sharing/Shared, ShareUpdating/ShareUpdated, Unsharing/Unshared, Cloning/Cloned. No group's list includes these files.
- `tests/Feature/Api/RoutesApiTest.php`: the five routes are added to `ROUTES`, and a test checks that the `{share}` routes enforce scoped bindings.
- `tests/Feature/Api/AuthApiTest.php`: a `share` route parameter is added, and the route count goes from 15 to 20.

Tests:
- `tests/Feature/Dashboard/ShareActionsTest.php` and `tests/Feature/Dashboard/CloneActionTest.php` cover:
  - the upsert, with no duplicate row;
  - the field-keyed refusals;
  - partial update and unshare;
  - owner-only management, and manage-global on a global dashboard;
  - clone copying placements but not shares;
  - the truncated default name;
  - rollback on a failed placement copy;
  - cloning a global dashboard;
  - the event pairs.
- `tests/Feature/Api/DashboardShareApiTest.php` and `tests/Feature/Api/DashboardCloneApiTest.php` cover:
  - routes and bindings;
  - 201 for a new share, then 200 on an upsert;
  - the field-keyed 422s;
  - owner-only update and destroy by share uuid;
  - 404 for a share reached through another dashboard, an unknown uuid, or a dashboard the user cannot see;
  - 401 for a guest;
  - the full `DashboardResource` returned from a clone.
- The four files pass: 68 tests. `composer analyse`, Pint and `composer test:types` passed on the build commit.
- Known red outside this group: `tests/Feature/OpenApiTest.php` fails, because `openapi.json` lacks the five new routes. Group 9 regenerates it under AC 13, where:
  - clone is `item`/`DashboardResource`;
  - shares index is `list`/`DashboardShareResource`;
  - store and update are `item`/`DashboardShareResource`;
  - destroy is `none`.

Deviations: none from the standards.

Notes for group 8 (MCP):
- Share tools should find a share as `ResolvesRouteShare` does: by uuid among `$dashboard->shares()`, with the `dashboard` relation set before the policy check.
- `wasRecentlyCreated` on the returned share tells a new share from an upsert.
- `CloneDashboardAction::execute($dashboard, $data, $actor)` takes the actor as its third argument.

## Group 4

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g4`. Commit 71fd911 holds all the code. The retry commit after it only restores this spec folder's `build.md` and `tasks.md` to their base version.

Files:
- `resources/views/app.blade.php`: the page is written in the AC 4 order:
  - the colour-mode script and the `window.Atrium` queue;
  - `window.__NUXT__`;
  - the import map, then the stylesheets (and the entry's modulepreload);
  - the boot JSON;
  - `<div id="__nuxt">`, the module scripts, and Nuxt's entry last.

  Every `<script>` carries the CSP nonce. That now includes the boot JSON and the new `__NUXT__` script.
- `src/Domains/Frontend/Services/AppPage.php`: the view data gains `nuxt`, which is `{config: {public: {}, app: {baseURL, buildAssetsDir, cdnURL}}}`:
  - `baseURL` is `ClientPath::url('/')`: the client path with Nuxt's trailing slash (`/`, `/atrium/`), as the browser harness and the spike verified;
  - `buildAssetsDir` is the folder of the build's entry (`/_nuxt/`);
  - `cdnURL` is the versioned `atrium.assets` URL of Atrium's build. So `{cdnURL}{buildAssetsDir}{file}` is the URL the page itself loads each file from.
- `src/Domains/Frontend/Services/FrontendAssets.php`: `atriumBaseUrl()` (Nuxt's `cdnURL`).
- `src/Domains/Frontend/FrontendServiceProvider.php`: `atrium.app` runs `[...atrium.client.middleware, CreateFreshApiToken::class]`.
  - It runs after the host's session, guard and Authorize, so only a user the gate admits gets the `laravel_token` cookie.
  - It is appended to the route, not to the config default, so a host that sets its own `client.middleware` still gets it.
- `src/Domains/Frontend/Http/Requests/ShowAppRequest.php`: docblock only.
- `config/atrium.php` (D-015): `routes.middleware` defaults to `['api', 'auth:api', Authorize::class]`.
  - The API Routes banner is rewritten. It now covers:
    - Passport's install (`passport:install`, the `passport` driver, `HasApiTokens`);
    - the page's cookie;
    - Authorize last;
    - another guard or a cross-origin client.
  - The Page banner says CreateFreshApiToken runs after `client.middleware`.
- `tests/TestCase.php`:
  - `PassportServiceProvider` is registered, as package discovery does for a host.
  - An `api` guard uses the `passport` driver. An RSA key pair is made once per process and set as `passport.private_key`/`public_key`, because Passport cannot build its guard without keys.
  - `be()` with no guard named signs the user in to the `api` guard as well. So `actingAs($user)` covers both the page's session and the API's `auth:api`, as the Passport cookie does in a browser. A named guard signs in to that guard alone.
- `workbench/app/Models/User.php`: `HasApiTokens`, `implements OAuthenticatable`.
- `workbench/app/Providers/WorkbenchServiceProvider.php`:
  - registers `PassportServiceProvider`, the `api` passport guard and the `users` provider model;
  - writes Passport's keys to `storage/` on the first boot of a fresh workbench, so `composer serve` keeps working under `auth:api`.
- Tests:
  - `tests/Feature/Frontend/AppPageTest.php` (new) covers:
    - the output order;
    - the `__NUXT__` `baseURL` for `/` and for `/admin/console`, and `public` as `{}`;
    - every build file at `{cdnURL}{buildAssetsDir}{file}`: the same URL the page uses, matched by `atrium.assets`, answering 200;
    - the nonce on all six scripts;
    - `CreateFreshApiToken` on `atrium.app`, and its cookie on the page;
    - no cookie on a page the gate refuses;
    - the one view: `assertViewIs('atrium::app')`, and `resources/views` holds `app.blade.php` alone.
  - `tests/Feature/Frontend/PlugAndPlayTest.php` (new): the host has only Passport's install (TestCase's keys and `api` guard, plus a `HasApiTokens` user model) and the default `/atrium` client path. It covers:
    - Atrium's own config is untouched.
    - The page and its deep links answer 200 as `atrium.app`.
    - Every `src`/`href` and import-map URL is an `atrium.assets` route and answers 200, with no `public/vendor/atrium`.
    - Every file in `dist/_nuxt` answers 200 at `{cdnURL}{buildAssetsDir}{file}`.
    - The page's `laravel_token` cookie plus its CSRF token sign the front end in to `atrium.shell` over `auth:api`. Users are signed in to `web` only, so the cookie is what does it.
    - The cookie with the wrong CSRF token answers 401, and so does a session without the cookie.
  - `ConfigTest`, `RoutesApiTest` and `PluginRoutesTest` assert the D-015 stack. `PluginRoutesTest` adds a user signed in to the `api` guard alone.

Outside the group's list:
- `tests/Feature/Frontend/PageTest.php`: the mount point is now `<div id="__nuxt"></div>`, and the boot-JSON regex allows the tag's nonce attribute. The group's Blade change would break it otherwise. The list names `AppPageTest.php`, which did not exist, so the new AC 4 cases are there and PageTest keeps its v2 cases.
- Retry: the first run committed this section and its task ticks inside the group's own worktree. The job worktree still had those two files uncommitted (other groups' sections), so merging `--g4` would have failed. The retry restored both files on `--g4` to their base version (6dee81f) and wrote the section and ticks here.

Tests:
- The first run's targeted runs (the gate runs the whole suite):
  - the group's files plus PageTest: 71 passed;
  - `tests/Feature/Api`, `Dashboard`, `Frontend`, `tests/Modes` and `ArchTest`: 316 passed;
  - shell, gate fallback, configured path, policy, settings, navigation, plugin, history, docs, removed-keys, `Screens` and `Integrations`: 653 passed;
  - `OpenApiTest` (22) and the search tests (97) passed. The new stack leaves `openapi.json` unchanged.
- `composer analyse` and `composer lint:check` pass.
- `vendor/bin/testbench route:list --name=atrium.app` boots the workbench and shows the stack, with CreateFreshApiToken last.
- The retry changed no code. The job branch has not moved since `--g4` was made from it (6dee81f), so nothing was rerun.

Notes for later groups:
- Group 10: `README.md` still documents `['web', 'auth', Authorize::class]` for the API, and `DocsTest` still expects it. Both need to move to the D-015 stack and Passport's install.
  - A test that signs in with `actingAs($user, 'web')` alone no longer reaches the API. `actingAs($user)` does (TestCase).
- Group 8: Passport's provider, keys and `api` guard are already in TestCase, so `Mcp::oauthRoutes()` and `auth:api` on the MCP route need no more test setup.
- Groups 6 and 8: under D-015 the API runs `auth:api`. A new API test that signs in with `actingAs($user)` works. One that names `'web'` gets 401.

Deviations: none from the standards.

## Wave 2 integration (groups 4, 6 and 7)

Merged `--g4`, `--g6`, then `--g7`, each with `--no-ff`. The only conflict was this file, in `--g7`. The job worktree's uncommitted copy of this file and `tasks.md` already held the three groups' sections and ticks (group 4's in no branch), so both files were set aside before the merges and restored as the resolution.

Fixes, so `composer test:unit` passes (1748 passed, 1 skipped):
- Removed a stale `vendor/orchestra/testbench-core/laravel/config/atrium.php`. That is not a tracked file. `CommandsTest` runs `atrium:install`, which publishes the config into Testbench's skeleton without `--force` and leaves it there. A run before group 4 had published the v2 `routes.middleware` (`['web', 'auth', Authorize::class]`), and every later run loaded that copy over the package's D-015 default. Six tests failed this way: `ConfigTest`, `RoutesApiTest`, `PluginRoutesTest` and three in `PlugAndPlayTest`. Deleting the copy in the test was tried and reverted: under `--parallel`, another process can list the folder and then `require` the deleted file.
- `workbench/app/OpenApi/AtriumOpenApi.php`: `DashboardShareResource` joins `RESOURCES`. `RESPONSES` gains group 6's five routes, with the statuses the spec and the requests give:
  - `clone`: 201, `item`, `DashboardResource` with `meta.abilities`;
  - `shares.index`: 200, `list`;
  - `shares.store`: 201 (an upsert answers 200);
  - `shares.update`: 200, `item`;
  - `shares.destroy`: 204, `none`.
- `tests/Feature/OpenApiTest.php`: `ATRIUM_OPENAPI_RESPONSES` gains the same five routes, as group 6's notes give them.
- `openapi.json` regenerated (`composer openapi:export`), and `ui/sdk/src/client/schema.d.ts` regenerated from it (`node ui/scripts/generate-client.mjs`). Group 6's routes and group 7's catalogue `defaults`/`settings` had left both stale.
- `dist/build.json` rebuilt (`pnpm -C ui build`, with Herd's Node 22 `pnpm`). Only the hash changed, because `schema.d.ts` is one of its sources.

Notes:
- Group 9 still owns AC 13: the SDK types (`ui/sdk/src/types/**`), `fixtures.test-d.ts`, `dashboard.test.ts` and a final regeneration. `composer test:ui` was not run.
- Next integration: if a merged group changes a `config/atrium.php` default, such as group 8's `atrium.mcp`, first delete `vendor/orchestra/testbench-core/laravel/config/atrium.php`. Otherwise the copy `CommandsTest` published keeps the old defaults.
- `composer analyse` and Pint on the changed PHP pass.

## Group 9

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g9`, commit 2ec6871. This is partial. AC 13 is done. AC 26 (the share dialog, clone and the widget settings form) is waiting on a decision about where those components live, which the run returned. No task is ticked yet.

Files:
- `tests/Feature/OpenApiTest.php`:
  - The abilities beside a dashboard are now `update`, `delete`, `share` and `clone`.
  - New: the v3 fields are documented: `DashboardResource` has `uuid`, `is_global`, `owned` and `permission`, and no `slug` or `is_shared`; `DashboardShareResource` has its five fields; `WidgetDefinitionResource` has `defaults` and `settings`.
  - New: the clone and share paths are on `{dashboard}` and `{share}`.
  - New: the freshness check fails on a stale document (one with a field removed).
- `openapi.json` regenerated (`composer openapi:export`). `ui/sdk/src/client/schema.d.ts` regenerated from it (`node ui/scripts/generate-client.mjs`).
- `ui/sdk/src/types/atrium.ts`:
  - New aliases: `AtriumDashboardPermission`, `AtriumDashboardShare`, `AtriumSharePermission`, `AtriumDashboardShareListResponse`, `AtriumDashboardShareResponse` and `AtriumWidgetSetting`.
  - The docs now describe `uuid`, `is_global`, `owned`/`permission`, and the widget `defaults`/`settings`.
  - `AtriumAbilities` now includes `share` and `clone`, through the generated client.
- `ui/sdk/locales/en.json`: the strings for the switcher's share and clone entries, the share dialog (`atrium.share.*`) and the settings form (`atrium.settings_form.*`). The UI that uses them is not built yet.
- `ui/app/test/browser/harness.ts`: the stubbed dashboard is the v3 payload (`uuid`, `is_global`, `owned`, `permission`, and four abilities).
- `dist/**` rebuilt with `pnpm -C ui build` (Herd's Node 22 `pnpm`). The entry script is 11143 bytes gzipped, against a 14646-byte budget.

Outside the group's list, needed by AC 13 and D-006 (the earlier groups' notes left these to group 9):
- `workbench/app/OpenApi/AtriumOpenApi.php`: `meta.abilities` documents `share` and `clone`, which `DashboardManager::abilities()` already sends.
- The SDK addresses dashboards by uuid (D-006). The regenerated client has no `slug`, so the typecheck needed this.
  - `composables/useAtriumDashboard.ts`: takes a uuid; the no-abilities default has four keys.
  - `components/AtriumDashboardPage.vue`: the `slug` prop becomes `uuid`, and the switcher links to `/d/{uuid}`.
  - `components/AtriumDashboardGrid.vue` and `components/AtriumWidget.vue`: the `dashboardSlug` prop becomes `dashboardUuid`.
  - `composables/useAtriumClient.ts`: the doc example.
- `ui/app/app/pages/d/[slug].vue`: passes `route.params.slug` as `uuid`. The route keeps v2's name `d-slug` and its `slug` param (AC 7 route snapshot). The param now holds the uuid.
- SDK tests:
  - `dashboard.test.ts`, `client.test.ts`, `widget.test.ts` and `registry.test.ts` use uuids and the four abilities.
  - `fixtures.test-d.ts`:
    - checks the new aliases, the dashboard's v3 fields, the four abilities and the widget settings shape;
    - compares `dashboard.json` against the contract with string literals widened (`Widened<T>`), because a JSON import types `"permission": "owner"` as `string`.

Tests:
- `pnpm -C ui typecheck` passes for the SDK, the app and the workbench.
- Pint passes on the changed PHP.
- As instructed, I did not run Pest, Vitest or `composer test:ui`; the gate runs them.

Deviations: none from the standards.

Open (returned as a decision): the dashboard switcher (`AtriumDashboardPage`) and edit mode (`AtriumDashboardGrid`) are SDK components exported to modules. The group's list puts the new UI in `ui/app/app/components/**`, and the spec puts "new SDK or module-facing APIs for sharing or clone" out of scope. The share dialog, clone and settings form need one of two things:
- they are built inside the SDK's dashboard components, outside the list; or
- the SDK components gain slots that the app fills, which is new module-facing API.

Tasks 9.1 (the Vitest UI cases), 9.2 (the components) and 9.3 are left for the retry once that is decided.

## Group 8 (salvaged)

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g8`, commit b04e67c.

What I found: the earlier build agent stopped without returning. There was no index lock and no merge or rebase in progress. Its work was uncommitted:
- the tests of 8.1, complete: `tests/Feature/Mcp/**` (the `McpCall` helper, the route, parity, annotations and per-domain tool tests) and the MCP rules in `tests/ArchTest.php`;
- three files of 8.2: the `AtriumTool` base with its error mapping, `ShellTool` and `SettingsIndexTool`. `SettingsIndexTool` imported a concern that did not exist.

What I committed, on top of that:
- `AtriumTool`: the HTTP request handed to the services now carries the tool's arguments as query, body and JSON, and no route. A request built from an earlier HTTP request no longer leaks that request's route or body.
- `Mcp/Concerns/ResolvesSettingsScreens`: the settings screens, resolved as the Settings requests resolve them. It sits outside `Tools/` so the tool arch rules see only tools.
- The other 16 tools, one per `atrium.*` API route. Each one runs in the route's order: the `viewAtrium` gate, the uuid lookup among visible dashboards (not found otherwise), the same policy checks, the same Data `rules()`, then the same action or service. Each answers with the route's payload.
  - Tools that send a JsonResource declare an `outputSchema` from its `schema()`. Destroy and unshare answer with a line of text.
  - Annotations follow the AC 12 table.
- `AtriumServer` (Keystone `Server`; `TOOLS` behind `ToolSearch`, as Roster does).
- `McpServiceProvider`: it registers `Mcp::oauthRoutes()` and the `atrium.mcp` web route from `atrium.mcp.path` and `.middleware`. This happens only when `atrium.mcp.enabled === true` and the path is set, and routes are not cached.
- `DomainServiceProvider` registers `McpServiceProvider`.
- `src/Testing/Parity.php`:
  - `check(?array $tools = null)` returns sorted `missing` route names and `stray` tool names (an extra tool for a covered route counts as stray), and never throws.
  - `EXCLUDED` is `['atrium.app', 'atrium.assets', 'atrium.mcp']`.
  - Plugin routes (`atrium.plugins.*`) are the plugins' own and are skipped.

Checks: Pint passes on the group's files, and PHPStan passes on `src/Domains/Mcp`, `src/Testing/Parity.php` and `DomainServiceProvider`. As instructed, I did not run Pest.

What is left:
- 8.3: run `vendor/bin/pest` (the gate).
- Outside this group's files: `docs/agent/standards/atrium/domains.md` lists eleven domains and should gain `Mcp`, per its own rule ("A new domain is added to this list").
- `SearchTool` repeats the route's `MAX_LENGTH` (255) and query rule, and `ResolvesSettingsScreens` repeats the Settings requests' screen resolution. The Mcp domain may not import another domain's requests (ArchTest), and neither rule lives in a Data class or service it could share.

## Groups 8 and 9 merged by hand (after run wf_9a7f68bc-109)

`--g8` (salvaged) and `--g9` (partial) merged into the job branch cleanly. `composer test:unit` then: 1846 of 1905 pass. All 58 failures are group 8's: every `tests/Feature/Mcp/*ToolsTest` call fails with `Tool [atrium-…] not found`, because `AtriumServer` registers its tools only behind `ToolSearch::class => self::TOOLS`, so `AtriumServer::tool()` cannot reach them by name; ArchTest also wants `AtriumTool` final (it is the abstract base, so the arch rule needs an exception or the base moves). Tasks 8.2 and 8.3 unticked so group 8 finishes this. Group 9 continues the AC 26 UI per D-016.

## Group 8

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g8`, commit aa6ec57, on the job branch after the hand merge (1981fe2). I checked the salvaged code (b04e67c) and kept it. The server, the 19 tools, `AtriumTool`, `McpServiceProvider` and `Parity` are unchanged. The merge failures came from the tests' harness, not from the tools.

Files:
- `tests/Feature/Mcp/McpCall.php`:
  - It now calls a tool the way a client does: through `AtriumServer`'s tool search (`execute-tools`), with Keystone's `McpTools::call()`, rather than `AtriumServer::tool()`. Keystone's `Server` offers its tools behind `ToolSearch`, so `tools/call` by name cannot reach them. The server keeps that convention.
  - `checkSchema: false` is passed, and McpCall keeps its own check: the no-resource routes (shell, search, settings, screens) declare no `outputSchema` (AC 11), which McpTools would fail.
  - New `wire()`: the `execute-tools` JSON text as it goes out. McpTools decodes it to arrays, which turns an empty `{}` into `[]`.
- `tests/Feature/Mcp/WidgetToolsTest.php`: the `"defaults":{}` case reads `McpCall::wire()`.
- `tests/ArchTest.php`: Pest's `ignoring()` holds only for the expectation it follows, so the abstract `AtriumTool` failed `toBeFinal()`. The rule is now four rules:
  - every tool extends `AtriumTool`, ignoring the base;
  - every tool is final, ignoring the base;
  - the base is abstract;
  - every class in `Tools/` has the `Tool` suffix.
- Outside the group's list: `tests/TestCase.php` registers `Laravel\Mcp\Server\McpServiceProvider`, as package discovery does for a host (it already did this for Passport). Without it, laravel/mcp's `resolving(Request::class)` callback never runs, so a tool's `Request` came in with no arguments. Every tool call then failed with `validation` ("The dashboard field is required").

Tests:
- One targeted run of `tests/Feature/Mcp` and `tests/ArchTest.php`, after the McpCall change and before the provider, arch and `wire()` fixes: 142 of 186 passed. Every failure I could read in the output was one of these three causes (the output was cut off after about 20 failures). A second targeted run after the fixes was refused by the runner. Per the instructions, the gate runs Pest.
- Pint passes on the changed tests. PHPStan passes on `src/Domains/Mcp`, `src/Testing/Parity.php`, `DomainServiceProvider` and `tests/TestCase.php`.

Deviations: none from the standards.

Still open, outside this group's files:
- `docs/agent/standards/atrium/domains.md` lists eleven domains. Its own rule says to add `Mcp`.
- `SearchTool` repeats the search route's query rule (`MAX_LENGTH` 255), and `ResolvesSettingsScreens` repeats the Settings requests' screen resolution. See "Group 8 (salvaged)".

Retry check (no code change; the branch stays at aa6ec57):
- `composer analyse` (PHPStan, whole package) and `composer lint:check` (Pint) pass on the `--g8` branch.
- I reviewed each of the 19 tools against its route's request: the gate, the uuid lookup among visible dashboards, the policy, the Data `rules()`, the action and the payload.
- I traced laravel/mcp's `ToolSearch`/`ToolInvoker` path. Error answers keep `isError`, `code`, `message` and the field-keyed `errors` through `execute_tools`, which `McpCall::fails()` reads.
- Pest was not run: the runner refused it, and the gate runs it. The `TestCase` provider change is required, not optional: `Laravel\Mcp\Server\McpServiceProvider::registerContainerCallbacks()` is what copies `mcp.request`'s arguments into a tool's `Request`.

## Group 9 (salvaged)

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g9`, commit f4b0b0d. This continues AC 26 per D-016, on top of the partial run (2ec6871) that did AC 13.

What I found: the build agent stopped without returning. There was no index lock and no merge or rebase in progress. Its work was uncommitted, and looked complete for 9.1 and 9.2:
- `AtriumShareDialog.vue` (internal, not exported): it lists the shares, and adds, edits (label and permission) and removes them. The label is required, and a 422 shows beside its field. It is built from `UModal`, `UFormField`, `UInput`, `USelect`, `UBadge`, `UButton` and `UAlert`. The data-testids are `share-dialog`, `share-add`, `share-edit` and `share-remove`.
- `AtriumWidgetSettingsForm.vue` (internal): one field per setting the widget validates or has a default for, with a number, switch or text control. The server's errors show per field. The data-testid is `widget-settings-form`.
- `AtriumDashboardPage.vue`: the switcher gains share (owner, not global, `abilities.share`) and clone (`abilities.clone`, `dashboard-clone`). Clone opens the copy.
- `AtriumDashboardGrid.vue`: in edit mode, a settings button for each placement of a widget with settings. It loads the catalogue under the picker's key. It sends settings without the values equal to the defaults (D-004). It routes a 422's `widgets.{i}.settings.{key}` errors to placement `i`'s form.
- `useAtriumDashboard.ts`: `shares`, `share`, `updateShare`, `unshare` and `clone` (clone refreshes the list).
- `en.json`: `atrium.share.label_required`. The other strings came from the partial run.
- Tests: `ui/sdk/test/sharing.test.ts` and `widget-settings.test.ts` are new, and `dashboard.test.ts` covers the composable's share and clone calls.

What I changed before committing:
- I moved the 422 helper `atriumFieldErrors` from `ui/sdk/src/utils/` (outside the list) to `ui/sdk/src/components/atriumFieldErrors.ts`. The Vite preset's `atriumSdkExports()` turns every value export in `utils/` into an auto-import from `@refactor-circus/atrium`, which does not export it. That had added a broken `atriumFieldErrors` entry to `ui/workbench/auto-imports.d.ts`. I removed that entry, so the file is back to its committed content.
- `pnpm -C ui typecheck` passes for the SDK, the app and the workbench.
- I rebuilt `dist/` with `pnpm -C ui build` (pnpm 10.18.0 through Corepack, Node 22). The entry is 11139 bytes gzipped, under the 14646-byte budget.
- `openapi.json` and `schema.d.ts` were not regenerated again. Nothing that feeds them has changed since 2ec6871: group 8 touched only `src/Domains/Mcp`, `Parity` and the domain provider, and the workbench leaves MCP off.

Committed: `dist/**`, the SDK components and composable, `en.json`, and the three SDK tests.

What is left:
- The same `pnpm -C ui build` rewrote two generated files outside the list: `ui/sdk/css/core-classes.css` and `ui/workbench/dist/atrium/build.json`. They are uncommitted in the `--g9` worktree because the runner refused to stage them. Commit them along with this group, or rerun `pnpm -C ui build` after the merge. Otherwise the dist diff and build-freshness checks see them as stale.
- 9.3: `composer test:ui` and `vendor/bin/pest` (the gate). As instructed, I did not run Vitest or Pest. The new Vitest cases have not been run since I moved the helper, but the typecheck passes.

Deviations: none from the standards.

## Group 9 (retry: 9.3)

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g9`. The AC 26 UI was already committed in f4b0b0d (salvaged), per D-016:
- `ui/sdk/src/components/AtriumShareDialog.vue` and `AtriumWidgetSettingsForm.vue`: internal, not exported. `atriumFieldErrors.ts` maps 422 errors to fields.
- `AtriumDashboardPage.vue`: `dashboard-share` (owner only, never on a global dashboard) and `dashboard-clone` in the switcher.
- `AtriumDashboardGrid.vue`: a settings button per placement in edit mode, only for widgets with settings; a 422's `widgets.{i}.settings.{key}` errors open that placement's form.
- `useAtriumDashboard.ts`: list, add, edit and remove shares, and clone, by uuid.
- `ui/sdk/locales/en.json`: the strings.
- Tests: `ui/sdk/test/sharing.test.ts`, `widget-settings.test.ts`, and the share and clone cases in `dashboard.test.ts`. They cover every data-testid that 9.1 names.
- `dist/**` rebuilt.

This retry:
- I checked that the salvaged work covers 9.1 and 9.2, then ticked 9.1, 9.2 and 9.3.
- I committed two build outputs that the salvaged rebuild left uncommitted. Both are outside the group's file list:
  - `ui/sdk/css/core-classes.css` gains `h-10`, which the share dialog uses;
  - `ui/workbench/dist/atrium/build.json` gets the matching new hash.
  
  Without them, the `composer test:ui` dist diff would see a stale tree.

Tests: as instructed, I did not run `composer test:ui` or `vendor/bin/pest`; the gate runs them (task 9.3).

Deviations: none from the standards.

## Group 10

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`, the job branch. No earlier group 10 work was on it, so this run did the whole group. Only the group's own files changed.

Tests (written first):
- `tests/Feature/NoIsSharedTest.php` (new, AC 15): searches `src/`, `config/`, `ui/sdk/src`, `ui/app`, `README.md` and `openapi.json` for `is_shared` and expects no match.
  - It skips `node_modules` and Nuxt's `.nuxt`/`.output` (installed or generated, not Atrium's sources).
  - It checks that every searched path exists, so the search can't pass on an empty tree.
  - A negative case proves the scanner reports `file:line` and skips `node_modules`.
- `tests/Feature/ChangelogUpgradeTest.php` (AC 27): new v3.0.0 cases.
  - A `## [v3.0.0]` heading above v2.0.0, with `### Upgrading from v2`.
  - One `####` topic each: "The Nuxt build", "is_shared removed", "New config and the Gate ability", "The MCP server", "Passport and OAuth". Each must hold that topic's key facts (shared API `2.0` and the v3 SDK pin; the migration name, "every shared dashboard", "every ownerless", Back up / clone, uuid; the four config sections and `Gate::define(`; `ATRIUM_MCP_ENABLED`, opt-in, `mcp/atrium`, `Mcp::oauthRoutes()`; `passport:install`, both stacks, `HasApiTokens`, `CreateFreshApiToken`, D-008/D-015).
  - The new routes and payload fields are named.
- `tests/Feature/DocsTest.php`:
  - AC 13: the README's "MCP server" section names `atrium.mcp` and the route path, read from `config('atrium.mcp.path')`. It also names the tool naming, the error codes and the annotations.
  - New: "Sharing and global dashboards", "Cloning a dashboard", "Widget settings", the v3 routes by uuid in "The API", no `{dashboard:slug}` or `->slug` in the README or Boost skill, and `Mcp` in "Package layout".
  - New: the Boost skill teaches v3 (Passport, MCP, audiences, the manage-global ability, clone, `->settings(`, the `#v3.0.0` pin, no `is_shared`). MODULES.md notes shared API `2.0`. `standards-feedback.md` has the two v3 rows.
  - Changed, per D-015's note for this group: "documents host-chosen auth" becomes "documents the Passport auth of the page and its API". It asserts `['api', 'auth:api', Authorize::class]`, `passport:install`, the `passport` driver, `HasApiTokens`, `CreateFreshApiToken` and `laravel_token`. "documents installing" now needs `passport:install`. "documents the front end" now needs Nuxt 4, `ssr: false`, `window.__NUXT__`, `#__nuxt`, shared API `2.0` and the `#v3.0.0` SDK pin, and no `#v2.0.0` pin.

Docs:
- `README.md`:
  - Intro and Installation: Passport's install is the only other host step.
  - Authentication rewritten for Passport: the API on `auth:api`, the page on the session plus `CreateFreshApiToken`, and token clients.
  - The front end: Nuxt 4, the page's output order with `window.__NUXT__` and `#__nuxt`, the boot order, shared API 2.0 and the v3 SDK pin.
  - New sections: "Sharing and global dashboards" (permissions, shares, audiences with a resolver example, global dashboards, the default dashboard), "Cloning a dashboard", "Widget settings" and "MCP server".
  - The API table now binds by uuid and lists the five new routes, and the payload line is the v3 one.
  - Also updated: Events (share model events and four new action pairs), Authorization (new endpoints, policies, an example without `is_shared`), Package layout (`Mcp`, `Contracts`, `Testing`, the Nuxt `ui/app`, `dist.mjs`), Configuration (the new keys and the D-015 default) and Testing (browser tests, dist check).
  - The README's audience-cleanup note is the one group 5 left for this group: an `eloquent.deleted` listener, each share deleted on its own, with a soft delete waiting for the force delete.
- `CHANGELOG.md`: the v3.0.0 entry.
  - An ordered upgrade list, starting with backing up.
  - The five topics.
  - Added and Changed lists. These include the default dashboard's 404, which replaces `{"data": null}`, and the note that a published `routes.middleware` keeps its v2 value, since `mergeConfigFrom` merges only top-level keys.
  - `Unreleased` now compares from v3.0.0. The release date is left as "Unreleased" for the release step.
- `MODULES.md`: §3 is now `ATRIUM_SHARED_API` = `2.0`, with a note that a 1.x module is refused and must be rebuilt (D-009). The §5 pin is `#v3.0.0`.
- `docs/agent/standards-feedback.md`: two rows (AC 28): `atrium/components` is stale and not followed, and the `models/stored-identifiers` uuid departure (D-006).
- `resources/boost/skills/atrium-development/SKILL.md`:
  - Updated: the description, Passport install and stacks, the v3 SDK pin and shared API 2.0, widget `settings`/`defaults`, events by uuid, the config keys, the v3 upgrade guide, key behaviours, anti-patterns and `Mcp` in the domain list.
  - New: an MCP step and a "Sharing, global dashboards and who may change them" step. The later steps are renumbered.

Tests run:
- Pint passes on the three test files.
- One targeted run of `DocsTest`, `ChangelogUpgradeTest` and `NoIsSharedTest` passed: 265 tests, 860 assertions.
- As instructed, I did not run the full suite, `composer test` or `composer test:ui`. 10.3 is ticked for the gate to run.

Deviations: none from the standards. The two standards-feedback rows record the spec's own departures.

Open, outside this group's files:
- `.github/pull_request_template.md` still pins the SDK at `github:refactor-circus/atrium#v2.0.0&path:ui/sdk`. Its DocsTest case ("has the integration release items") still expects that pin, so it was left as is. Moving it to `#v3.0.0` belongs to the release step.
- `docs/agent/standards/atrium/domains.md` still lists eleven domains without `Mcp`. Group 8 noted this, and the standard's own rule says to add it.
- `CLAUDE.md` was not reviewed for v3. It is not in any group's list.

## Group 10 (salvaged)

What I found:
- No `index.lock`, and no merge or rebase in progress. The worktree was clean.
- `git status --porcelain` and `git diff` on the group's paths showed nothing uncommitted.
- The build agent had already committed the whole group as bcefcb9, "group 10 Docs, release and final gate". That commit holds README.md, CHANGELOG.md, MODULES.md, `docs/agent/standards-feedback.md`, the Boost skill, the three test files, and its own tasks.md ticks and build.md section (above).
- A spot check found no `is_shared` in `README.md`, `src/`, `config/` or `openapi.json`.

What I committed:
- Only this note. No group file needed any change.

What is left:
- 10.3 (`composer test` and `composer test:ui`) was ticked by the build agent but never run in full. That agent ran only a targeted run of the group's three test files: 265 tests passed. As instructed, I did not run the suite. The gate's run is what checks 10.3.
- The open items in the Group 10 section above are still open. They are outside this group's files.

## Group 10 (retry: 10.1, 10.2, 10.3)

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`. I kept the work committed in bcefcb9 and checked it against the tasks. No group file needed a change.
- 10.1: `tests/Feature/DocsTest.php`, `tests/Feature/ChangelogUpgradeTest.php` and `tests/Feature/NoIsSharedTest.php` are present and cover AC 13, 15, 27 and 28 as the Group 10 section above describes.
- 10.2:
  - The README has the "Sharing and global dashboards", "Cloning a dashboard", "Widget settings", "MCP server" (naming `atrium.mcp` and `mcp/atrium`), Passport "Authentication" and Nuxt "The front end" sections.
  - The CHANGELOG has `## [v3.0.0]` and `### Upgrading from v2` with the five `####` topics.
  - MODULES.md §3 reads `ATRIUM_SHARED_API` = `2.0`, with the `#v3.0.0` pin.
  - `standards-feedback.md` has the `atrium/components` and `models/stored-identifiers` rows.
  - The Boost skill covers Passport, MCP, `->settings(` and the `#v3.0.0` pin.
- AC 15 spot check: searching `src/`, `config/`, `ui/sdk/src`, `ui/app` (without `node_modules`, `.nuxt` and `.output`), `README.md` and `openapi.json` for `is_shared` finds nothing.

Files: this note only.

Tests: as instructed, I did not run `composer test` or `composer test:ui`. 10.3 stays ticked so the gate runs them.

Deviations: none.

## Rework round 1

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`.

- **minor, authorization (is_default from an edit share).** `UpdateDashboardAction` now has a domain guard. When the actor is not the owner and sends an `is_default` that differs from the stored flag, it throws a 422 keyed `is_default`. Defaults are per owner (AC 21). Because the guard is in the action, the HTTP request and the MCP tool refuse alike: a 422 over HTTP, a `validation` error keyed `is_default` from MCP.
  - Sending the flag the dashboard already has is not refused. That matches the `is_global` rule.
  - These cases are not refused either: no actor (the host's own code), and a dashboard turned global (which clears the flag) or personal (which makes the actor the owner) in the same call.
  - Tests: `tests/Feature/Dashboard/VisibilityTest.php` covers an edit sharee refused, the same value accepted, and the owner allowed. `tests/Feature/Mcp/DashboardToolsTest.php` covers HTTP and MCP refusing the edit sharee, with the flag and version unchanged.
  - The README's default-dashboard section and the update tool's `is_default` description now say only the owner may change the flag.
- **major, standards (atrium/domains).** `docs/agent/standards/atrium/domains.md` now:
  - counts twelve domains;
  - describes the `Mcp` domain: `AtriumServer`, `Tools/` on `AtriumTool`, `McpServiceProvider`, the opt-in `atrium.mcp` route and `Mcp::oauthRoutes()`, and Parity with its exclusions;
  - gives the `['api', 'auth:api', Authorize::class]` middleware default (D-015);
  - binds by `{dashboard:uuid}` (D-006), with `{share:uuid}` and the clone and share routes listed;
  - replaces the stale v1 morph-alias line with the `atrium.dashboard_share` alias.
- **minor, standards (actions/actions-events).** `CreateDashboardAction`, `UpdateDashboardAction`, `SaveDashboardLayoutAction` and `DeleteDashboardAction` now use `Tables::db()->transaction()` instead of `DB::transaction()`.
- **minor, standards (data/data-objects).** The store, update, clone, shares-store and shares-update tools build their Data with `XData::from($this->input($request))`. The new `AtriumTool::input()` gives the arguments without `dashboard` and `share`.
  - Contrary to the finding, `UpdateDashboardData::rules()` takes no context, so the update tool was converted too.
  - Only the layout tool keeps `validate()` and then `fromValidated()`. Its rules take the dashboard, and its placements are rebuilt between validation and the Data.
- **nit, duplication.** The share lookup now lives in one place: `DashboardManager::findShareOrFail($dashboard, $uuid)`. It checks the uuid, looks the share up among the dashboard's shares, sets the `dashboard` relation, and throws `ModelNotFoundException`. `ResolvesRouteShare::share()` and `AtriumTool::share()` both call it.
  - Side effect: Scramble no longer infers a stray `DashboardShareModel` component, which had exposed `id` and `dashboard_id`. `openapi.json` was re-exported, `ui/sdk/src/client/schema.d.ts` was regenerated (`node ui/scripts/generate-client.mjs`), and `dist/` was rebuilt (`node ui/scripts/dist.mjs`).
  - After the rebuild, only `dist/build.json`'s source hash changed: every built file is byte-identical, since the client file is types only.
- **nit, spec drift (Parity plugin routes).** The README's MCP section now names the `atrium.plugins.*` exemption (`Parity::PLUGIN_ROUTES`) next to the `EXCLUDED` routes.
- **nit, verification gap (`composer test:ui`).** Still not run: pnpm is not installed here. The Nuxt build itself ran (local Node 25.9.0; `.nvmrc` pins 26.13.1). The entry script is 11139 bytes gzipped, against a budget of 14646. Typecheck, Vitest, the browser spike and `dist:check` still need `composer test:ui` where pnpm is available.

Files: README.md, dist/build.json, docs/agent/standards/atrium/domains.md, openapi.json, ui/sdk/src/client/schema.d.ts, and in `src/Domains/`:
- `Dashboard/Actions/{Create,Update,Delete}DashboardAction.php` and `SaveDashboardLayoutAction.php`
- `Dashboard/Http/Requests/Shares/Concerns/ResolvesRouteShare.php` and `Dashboard/Services/DashboardManager.php`
- `Mcp/Tools/AtriumTool.php` and `Mcp/Tools/Dashboards{Store,Update,Clone,SharesStore,SharesUpdate}Tool.php`

Tests: tests/Feature/Dashboard/VisibilityTest.php and tests/Feature/Mcp/DashboardToolsTest.php.

Test results:
- `composer test:unit`: 1955 passed, 1 skipped.
- `composer analyse`: 0 errors.
- `composer lint:check`: passed.

Deviations: none.

## Rework round 2

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`.

- **blocker, gate (`ringside check`: generated files stale).** Ran `composer exec ringside sync` in the worktree. It synced 25 standards and wrote 2 files. `composer exec ringside check` now passes.
  - The regenerated files are `docs/agent/standards.index.yml`, `docs/agent/standards.summary.md` and `.agents/`. They are git-ignored, by `.gitignore` and `.git/info/exclude`, so the sync leaves nothing to commit. This note is the only tracked change.

Files: this note only.

Test results:
- `composer test:unit`: 1955 passed, 1 skipped.
- `composer exec ringside check`: passed.

Deviations: none.

## Group 11

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`. The branch had no earlier group 11 work. pnpm was run through a shim placed first on PATH (`npx -y pnpm@10.18.0 "$@"`, in the session scratchpad).

The two browser failures:
- **The boot order (`boot.test.ts`).** The integration guard was already added only once. A temporary stack capture showed that it is the only guard Atrium adds. The four extra "guard" entries are Nuxt's own one-shot `router.beforeEach` calls, which come after the first navigation:
  - scroll restoration in the router's `scrollBehavior`;
  - the `<NuxtLayout>` and `<NuxtPage>` hydration guards;
  - `nuxt:prefetch`'s layout guard on `app:mounted`.
  
  The `boot` fixture logged every `beforeEach` call, so it counted those too. It now logs only the guards added between its `setup()` and the first navigation, which is the boot order. The test's header says why: the guard is added once and runs on every navigation, and Nuxt's later guards are not part of the boot. The expected log is unchanged. The fixture's `dist/` was rebuilt (`node test/fixtures/modules/build.mjs boot`).
- **The settings card (`shell.test.ts`).** When `<UPageCard>` has `to`, it passes its attributes to its overlay `<a>` (`inheritAttrs: false`, `v-bind="{ to, target, ...$attrs }"`). That link is 0px wide, so Playwright treats it as hidden. v2.0.0 put the testid in the same place; happy-dom never checked visibility. `pages/settings/index.vue` now wraps each card in a grid cell (`<div class="grid">`), and that cell carries `atrium-settings-{key}`. The testid's name is unchanged (AC 7). The test now also checks that the card holds the "Shop settings" link to `/atrium/settings/demo`.

Files:
- `ui/app/app/pages/settings/index.vue`
- `ui/app/test/browser/boot.test.ts`, `ui/app/test/browser/shell.test.ts`
- `ui/app/test/fixtures/modules/boot/src/atrium.ts`, `ui/app/test/fixtures/modules/boot/dist/atrium/{atrium.js,build.json}`
- `dist/build.json`, `dist/_nuxt/` (the settings page chunk and the chunk that imports it were rebuilt)

Tests:
- Browser tests: 3 files, 14 passed.
- `composer test:ui` (shim on PATH) passed end to end:
  - client and theme checks, then typecheck;
  - SDK Vitest: 286 passed;
  - browser tests: 14 passed;
  - `dist/ matches a fresh build`, with the entry script at 11139 bytes gzipped against a 14646-byte budget;
  - the consumer build, then build.
- `pest tests/Feature/Frontend`: 67 passed.
- As instructed, the full `composer test` was not run. 11.2 is ticked for the gate to run.

Deviations: none.

## Review round 1 fixes

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash`.

- **major, data loss (layout save by an editor who cannot use a widget).** `SaveDashboardLayoutAction::handle()` takes an optional third argument, `?Closure $mayUse` (`Closure(string): bool`, by widget key). With it, the dashboard's placements of installed widgets the actor may not use are left as they are, as orphaned ones are: never deleted, and never updated, even when the layout names their uuid (under any `widget_key`). Their settings are not checked either. Null, for code that vouches for the layout, keeps the old behaviour.
  - `SaveDashboardLayoutRequest` and `DashboardsLayoutTool` pass `fn ($key) => isset($available[$key])` from `WidgetRegistry::available()`, the same set they already filter submitted placements by.
  - A closure, not an array of keys: `tests/ArchTest.php` refuses an `array` parameter on any action's `handle()`. The closure is context, like the `?Model $actor` of the clone and update actions.
  - Tests: `VisibilityTest` has an edit sharee who may not use `app.ann-only`. He sends Ann's placement back moved, then leaves it out and names its uuid under `app.orders` with new settings. The placement keeps its widget, grid and settings, and Ann can still remove it. `DashboardToolsTest` covers the same case through the MCP tool.
- **minor, data exposure (settings of a placement the viewer may not use).** `PlacementResolver::denied()` lists, by uuid, the placements (lazy or not) whose installed widget the user may not use. `DashboardManager::resource()` hands that list in with `DashboardResource::deniedPlacements()`, and `DashboardWidgetResource::denied()` then sends `settings: {}`. The decision is made before the resource is built, as `DashboardResource`'s docblock requires, so no resource reads the request.
  - The single-placement routes already answer 404 for such a widget.
  - A clone still copies the stored settings into the copy, but the copy's response now hides them while the actor may not use the widget.
  - The `settings` schema description is unchanged. A change there would need `openapi.json`, the SDK client and `dist/` regenerated, and pnpm is not installed here. The resource docblock documents the behaviour.
  - Test: `VisibilityTest` checks that a viewer gets `{}` for an eager placement and a lazy one, gets the stored settings of a widget he may use, and never receives the secret. The owner still sees it.
- **minor, configuration (MCP path and middleware with no default).** `McpServiceProvider` reads `atrium.mcp.path` with default `'mcp/atrium'` and `atrium.mcp.middleware` with default `['auth:api', Authorize::class]` when the key is absent. An explicit empty or non-string path still registers nothing.
  - Test: `McpServerRouteTest::test_an_absent_path_or_middleware_falls_back_to_the_default` covers a published `atrium.mcp` with only `enabled => true`.
- **minor, standards docs.** The Top level bullet in `docs/agent/standards/atrium/domains.md` now lists `Contracts\ResolvesAudiences` and `Testing\` (`Parity` and the existing `ResetsScreenExtensions`). `ringside sync` was rerun, so `ringside check` passes. The regenerated files are git-ignored.

Files:
- `docs/agent/standards/atrium/domains.md`
- `src/Domains/Dashboard/Actions/SaveDashboardLayoutAction.php`, `Data/SaveDashboardLayoutData.php` (docblock only), `Http/Requests/SaveDashboardLayoutRequest.php`
- `src/Domains/Dashboard/Resources/DashboardResource.php`, `Resources/DashboardWidgetResource.php`, `Services/DashboardManager.php`, `Services/PlacementResolver.php`
- `src/Domains/Mcp/McpServiceProvider.php`, `src/Domains/Mcp/Tools/DashboardsLayoutTool.php`
- `tests/Feature/Dashboard/VisibilityTest.php`, `tests/Feature/Mcp/DashboardToolsTest.php`, `tests/Feature/Mcp/McpServerRouteTest.php`

Outside the findings' file lists: `DashboardResource.php`, `DashboardManager.php` and `SaveDashboardLayoutData.php`, to hand the denied placements to the resource and to keep the Data docblock accurate.

Test results:
- `composer test:unit`: 1959 passed, 1 skipped.
- `composer analyse`: 0 errors.
- `composer lint:check`: passed.
- `composer test:types`: 100%.
- `composer exec ringside check`: passed.

Deviations: none.
