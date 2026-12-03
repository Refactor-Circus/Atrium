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

Branch `ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash--g7`. The code and tests landed in cbceb66, from an earlier run that stopped before the bookkeeping. On the retry I checked that commit against AC 24 and 25, kept it, ticked the tasks and wrote this section.

Files:
- `src/Domains/Widgets/Data/WidgetDefinition.php`:
  - `settings(array $rules)` and `defaults(array $defaults)` (both optional) and their `public private(set)` properties;
  - `settingsFor(array $stored)`, which is `array_replace($defaults, $stored)`;
  - `validateSettings(array $stored, string $attribute = 'settings')`: it validates the merged settings and throws a `ValidationException` keyed `{attribute}.{key}`. With no rules, anything passes (as in v2);
  - `resolveData()` passes the merged settings to the resolver.
- `src/Domains/Widgets/Http/Resources/WidgetDefinitionResource.php`: `defaults` is sent as `(object)`, so it is `{}` when empty. `settings` is a list of `{key, required}`, where `required` means the rule contains a bare `required` (`required_if` and the like don't count). Both are in `schema()`.
- `src/Domains/Dashboard/Actions/SaveDashboardLayoutAction.php`: it takes `WidgetRegistry` in its constructor. Inside the transaction, after the version claim, `guardSettings()` checks every placement, including ones sent unchanged:
  - An existing placement is checked against the widget it was made for; a new one against the `widget_key` it was sent with.
  - Unregistered widgets are skipped (v2 D-006).
  - All failures are gathered into one 422 keyed `widgets.{i}.settings.{key}`.
  - Settings are stored exactly as submitted.
- `src/Domains/Dashboard/Resources/DashboardWidgetResource.php`: `settings` is `settingsFor(stored)`. An orphaned placement sends its stored settings unchanged. The `schema()` description says so.
- `src/Domains/Dashboard/Data/WidgetPlacementData.php`: docblock only. `rules()` stays structural.
- Tests: `tests/Feature/Widgets/WidgetSettingsTest.php` (the definition API, and the action guard: errors keyed per placement, unchanged placements checked, an old placement failing new rules rolls the save back, uninstalled placements left unchecked, no defaults stored, a later default change reaches existing placements) and `tests/Feature/Api/WidgetSettingsApiTest.php` (the catalogue's `defaults: {}` and `settings`, its `schema()`, the HTTP 422, merged settings in the layout response).
- Outside the group's list (all needed by this group's change):
  - `src/Domains/Dashboard/Http/Requests/SaveDashboardLayoutRequest.php`: `allowedWidgets()` no longer re-indexes with `array_values`. It still drops placements the user may not place, but the rest keep their payload index, so `widgets.{i}.settings.{key}` names the placement the client sent. The action re-indexes when it writes.
  - `tests/Feature/Api/WidgetApiTest.php` and `tests/Feature/Api/ContractFixturesTest.php`: they now expect the new `defaults` and `settings` keys in the catalogue.
  - `ui/sdk/test/fixtures/integrations/{impex,polycart,roster,showroom}.json`: the same two keys added to each widget.

Tests:
- The suite was not run on this retry (the gate runs it).
- Expected red outside this group: `tests/Feature/OpenApiTest.php`. `WidgetDefinitionResource::schema()` gains `defaults` and `settings`, and the placement `settings` description changes, so `openapi.json` and `ui/sdk/src/client/schema.d.ts` are stale until group 9 regenerates them (AC 13; the files are in group 9's list). If the gate needs it green first, regenerate them as the wave 1 integration did: `composer openapi:export`, then `generate:client`.

Deviations: none.
