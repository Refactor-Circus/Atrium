# Tasks: Atrium v3: Nuxt front end, MCP parity, dashboard sharing

## Group 1: Nuxt spike (blocking)
depends on: none
files: ui/app/nuxt.config.ts, ui/app/package.json, ui/app/app/**, ui/app/src/shared/*.ts, ui/app/test/browser/**, ui/app/test/fixtures/modules/**, ui/app/vitest.browser.config.ts, ui/sdk/vite/shared.mjs, ui/pnpm-lock.yaml, ui/package.json
criteria: 1

- [x] 1.1 Write the browser-mode test (Vitest browser or Playwright):
  - a fixture module built against the v3 SDK, committed as a built artifact, registers a route, a widget and a screen extension;
  - it shares the app's `vue`, Pinia store and router instances;
  - a 1.x-built fixture is refused while the other modules still load.
- [x] 1.2 Scaffold `ui/app` as a Nuxt 4 SPA (`ssr: false`, `@nuxt/ui`, `@pinia/nuxt`).
  - Add the eight shared specifiers as client rollup entries via `vite:extendConfig` with `preserveEntrySignatures: 'exports-only'`.
  - Bump `ATRIUM_SHARED_API` to 2.0.
  - Install the modules in a client plugin.
  - Read `app.baseURL`, `buildAssetsDir` and `cdnURL` from `window.__NUXT__` at runtime.
- [x] 1.3 If instance sharing cannot be made to pass, stop: report `needs-decision` and do not fall back to Vite or to Nuxt layers.
- [x] 1.4 Run the browser test, then `vendor/bin/pest`; all green.

## Group 2: Config and dependencies
depends on: none
files: composer.json, composer.lock, config/atrium.php, tests/Feature/ConfigTest.php
criteria: 9

- [x] 2.1 Write config tests:
  - `atrium.mcp` defaults: `enabled` false and boolean-coerced, `path` `mcp/atrium`, `middleware` `['auth:api', Authorize::class]`;
  - `atrium.audiences` types and resolver;
  - `atrium.abilities.manage_global_dashboards`;
  - `atrium.tables.dashboard_shares`;
  - `atrium.routes.middleware` default `['auth:api']`.
- [x] 2.2 Require `laravel/mcp` and `laravel/passport`. Add the config sections, each with its banner.
- [x] 2.3 Run `vendor/bin/pest`; all green.

## Group 3: Nuxt app conversion and the Node gate
depends on: 1
files: ui/app/**, ui/sdk/src/**, ui/sdk/css/core-classes.css, ui/scripts/**, ui/package.json, ui/pnpm-lock.yaml, dist/**, ui/workbench/**, tests/Feature/Frontend/BuildManifestTest.php, tests/fixtures/v2-entry/**
criteria: 2, 3, 6, 7, 8

- [x] 3.1 Write tests:
  - `build.json`: the shape, the specifier keys, the files existing, and an export-name snapshot;
  - a route-name snapshot;
  - the boot-order event log and the skip behaviour, in browser mode;
  - `dist/` matches a fresh build;
  - the `build.json` hashes match the files;
  - the gzip entry-size gate at 1.5x the v2.0.0 baseline fixture.
- [x] 3.2 Port the v2 pages, layouts and `App.vue` into Nuxt conventions, keeping route names and data-testids.
  - Remove `ui/app/vite.config.ts` and `src/main.ts`.
  - The build hook writes `dist/build.json` and `core-classes.css`.
  - The mount point becomes `#__nuxt`, and `watchFieldRows` targets it.
- [x] 3.3 Wire `composer test:ui`: typecheck, build, Vitest, the consumer build, the browser test, the dist diff and the size gate. Rebuild `dist/`.
- [x] 3.4 Run `composer test:ui` and `vendor/bin/pest`; all green.

## Group 4: Blade page, Frontend domain, Passport auth
depends on: 2, 3
files: resources/views/app.blade.php, src/Domains/Frontend/**, workbench/**, tests/Feature/Frontend/AppPageTest.php, tests/Feature/Frontend/PlugAndPlayTest.php, tests/TestCase.php, config/atrium.php, tests/Feature/ConfigTest.php, tests/Feature/Api/RoutesApiTest.php, tests/Feature/PluginRoutesTest.php
criteria: 4, 5

- [x] 4.1 Write tests:
  - the page's output order;
  - `window.__NUXT__` with `baseURL` equal to `client_path` and `buildAssetsDir`/`cdnURL` resolving to `atrium.assets`;
  - the CSP nonce on every script;
  - `CreateFreshApiToken` on `atrium.app`;
  - every referenced asset answers 200 without a public symlink;
  - a deep link under `client_path` answers 200;
  - the ArchTest one-view rule still holds.
  - The Testbench fixture sets up Passport keys and a `HasApiTokens` user.
- [x] 4.1b Per D-015, set the `atrium.routes.middleware` default to `['api', 'auth:api', Authorize::class]`, add an `api` Passport guard in `tests/TestCase.php`, and update `ConfigTest`, `RoutesApiTest` and `PluginRoutesTest` to assert it.
- [x] 4.2 Add the Nuxt runtime config to the view data. Update the Blade page (mount `#__nuxt`, Nuxt entry last). Apply `CreateFreshApiToken`.
- [x] 4.3 Run `vendor/bin/pest`; all green.

## Group 5: Sharing data layer, global dashboards, uuid addressing
depends on: 2
files: database/migrations/2026_12_03_000000_atrium_v3_dashboard_sharing.php, src/Contracts/ResolvesAudiences.php, src/Domains/Dashboard/Models/**, src/Domains/Dashboard/Enums/**, src/Domains/Dashboard/Support/**, src/Domains/Dashboard/Services/**, src/Domains/Dashboard/Policies/**, src/Domains/Dashboard/Events/**, src/Domains/Dashboard/Resources/DashboardResource.php, src/Domains/Dashboard/Data/CreateDashboardData.php, src/Domains/Dashboard/Data/UpdateDashboardData.php, src/Domains/Dashboard/Actions/CreateDashboardAction.php, src/Domains/Dashboard/Actions/UpdateDashboardAction.php, src/Domains/Dashboard/Actions/DeleteDashboardAction.php, src/Domains/Dashboard/DashboardServiceProvider.php, src/Domains/Dashboard/routes.php, src/Domains/Dashboard/Http/Controllers/DashboardController.php, src/Domains/Dashboard/Http/Controllers/DashboardLayoutController.php, src/Domains/Dashboard/Http/Controllers/DashboardWidgetController.php, src/Domains/Dashboard/Http/Requests/**, tests/Feature/Dashboard/**, tests/Feature/PolicyTest.php, tests/Feature/EventsTest.php, tests/Feature/DashboardPersistenceTest.php, tests/Feature/WidgetRegistryTest.php, tests/Feature/Api/DashboardApiTest.php, tests/Feature/Api/DashboardLayoutApiTest.php, tests/Feature/Api/WidgetApiTest.php, tests/Feature/Api/AuthApiTest.php, tests/Fixtures/Team*.php
criteria: 14, 15, 16, 17, 18, 20, 21, 22

- [x] 5.1 Write tests:
  - the migration: step order, deleting shared and ownerless rows with their placements, the deleted count, renamed tables, `down()`;
  - audiences: scoped memo, the Team fixture resolver, the error for a non-Eloquent provider;
  - visibility and edit-through-share, and the viewer-actor widget resolution;
  - `is_global` toggled both ways and the ability gate;
  - the payload fields `is_global`, `owned` and `permission`;
  - the default-dashboard tiers;
  - share model events;
  - uuid route binding.
- [x] 5.2 Implement:
  - the migration (shares table with `label`, `is_global`, deletes, dropping `is_shared` and `slug`);
  - `DashboardShareModel` with its morph alias and audience-deletion cleanup;
  - `SharePermission`, `ResolvesAudiences`, `UserAudienceResolver` and scoped `Audiences`;
  - the policy and `visibleTo`;
  - `DashboardManager` (`current`, `abilities`);
  - `DashboardResource` and its `schema()`;
  - `is_global` in the create and update Data and actions;
  - removing `is_shared` everywhere in PHP;
  - `{dashboard:uuid}` binding.
- [x] 5.3 Run `vendor/bin/pest`; all green.

## Group 6: Share, update-share, unshare and clone actions with HTTP
depends on: 5
files: src/Domains/Dashboard/Actions/ShareDashboardAction.php, src/Domains/Dashboard/Actions/UpdateDashboardShareAction.php, src/Domains/Dashboard/Actions/UnshareDashboardAction.php, src/Domains/Dashboard/Actions/CloneDashboardAction.php, src/Domains/Dashboard/Data/ShareDashboardData.php, src/Domains/Dashboard/Data/UpdateDashboardShareData.php, src/Domains/Dashboard/Data/CloneDashboardData.php, src/Domains/Dashboard/Http/Controllers/DashboardShareController.php, src/Domains/Dashboard/Http/Controllers/DashboardCloneController.php, src/Domains/Dashboard/Http/Requests/Shares/**, src/Domains/Dashboard/Http/Requests/CloneDashboardRequest.php, src/Domains/Dashboard/Resources/DashboardShareResource.php, src/Domains/Dashboard/routes.php, tests/Feature/Dashboard/ShareActionsTest.php, tests/Feature/Dashboard/CloneActionTest.php, tests/Feature/Api/DashboardShareApiTest.php, tests/Feature/Api/DashboardCloneApiTest.php
criteria: 19, 22, 23

- [x] 6.1 Write action tests:
  - share upserts `permission` and `label`: 201 for a new pair, 200 for an existing one, no duplicate row;
  - the field-keyed 422s: `audience_type`, `audience_id`, self-share, a global dashboard, `permission`, `label`;
  - update-share and unshare are owner-only;
  - clone: copies placements, not shares; `"{name} (copy)"` truncated to the max length; a failure rolls back; a global dashboard clones into an owned, non-global, non-default copy; a dashboard the user cannot see is not found;
  - the action event pairs fire.
- [x] 6.2 Write HTTP wiring tests for the share routes `.index`, `.store`, `.update` and `.destroy`, and for `atrium.dashboards.clone`.
- [x] 6.3 Implement the actions, Data classes, controllers, requests and `DashboardShareResource`, and add the routes.
- [x] 6.4 Run `vendor/bin/pest`; all green.

## Group 7: Widget settings
depends on: 5
files: src/Domains/Widgets/Data/WidgetDefinition.php, src/Domains/Widgets/Http/Resources/WidgetDefinitionResource.php, src/Domains/Dashboard/Actions/SaveDashboardLayoutAction.php, src/Domains/Dashboard/Resources/DashboardWidgetResource.php, src/Domains/Dashboard/Data/WidgetPlacementData.php, tests/Feature/Widgets/WidgetSettingsTest.php, tests/Feature/Api/WidgetSettingsApiTest.php
criteria: 24, 25

- [x] 7.1 Write tests:
  - `settings()` and `defaults()`;
  - the catalogue sends `defaults` as an object (`{}` when empty) and `settings` as `[{key, required}]`;
  - every installed placement is validated on save, with errors keyed `widgets.{i}.settings.{key}`;
  - uninstalled placements are left unchecked;
  - stored settings hold no defaults, and a later change to a default reaches existing placements.
- [x] 7.2 Implement `settings`, `defaults`, `validateSettings` and `settingsFor`. Add the guard to `SaveDashboardLayoutAction`. Update the resources and their `schema()`.
- [x] 7.3 Run `vendor/bin/pest`; all green.

## Group 8: MCP domain and parity
depends on: 2, 6, 7
files: src/Domains/Mcp/**, src/Domains/DomainServiceProvider.php, src/Testing/Parity.php, tests/Feature/Mcp/**, tests/ArchTest.php
criteria: 9, 10, 11, 12

- [x] 8.1 Write tests:
  - the MCP route and `Mcp::oauthRoutes()` are registered only when `enabled === true`;
  - `Parity::check()` returns empty lists, and a negative test catches a missing and a stray tool;
  - per domain, the success payload matches HTTP, and denials carry the codes `forbidden`, `not_found`, `validation` and `conflict`, with field keys for validation;
  - an annotations reflection table;
  - ArchTest rules for the tools.
- [x] 8.2 Implement `McpServiceProvider`, `AtriumServer`, the `AtriumTool` base with its error mapping, one tool per `atrium.*` API route, and `Parity`.
- [x] 8.3 Run `vendor/bin/pest`; all green.

## Group 9: OpenAPI, SDK types and the front-end sharing, clone and settings UI
depends on: 3, 6, 7
files: openapi.json, ui/sdk/src/client/schema.d.ts, ui/sdk/src/types/**, ui/sdk/locales/**, ui/sdk/src/components/**, ui/sdk/src/composables/**, ui/sdk/test/**, ui/app/test/**, dist/**, tests/Feature/OpenApiTest.php
criteria: 13, 26

- [x] 9.1 Write tests:
  - `OpenApiTest` fails on a stale file;
  - Vitest: the owner sees share and a non-owner does not; the share dialog adds, edits and removes shares with a required label; clone is in the switcher; the settings form shows server field errors and is absent for widgets without settings; the data-testids `share-dialog`, `share-add`, `share-edit`, `share-remove`, `dashboard-clone` and `widget-settings-form` are present.
- [x] 9.2 Regenerate `openapi.json` and `schema.d.ts`. Build the share dialog, clone and the settings form from deck components, with i18n strings. Rebuild `dist/`.
- [x] 9.3 Run `composer test:ui` and `vendor/bin/pest`; all green.

## Group 10: Docs, release and final gate
depends on: 4, 8, 9
files: README.md, CHANGELOG.md, MODULES.md, docs/agent/standards-feedback.md, resources/boost/**, tests/Feature/DocsTest.php, tests/Feature/ChangelogUpgradeTest.php, tests/Feature/NoIsSharedTest.php
criteria: 13, 15, 27, 28

- [x] 10.1 Write tests:
  - the README documents `atrium.mcp` and the MCP route path;
  - the CHANGELOG has a `3.0.0` heading and the five upgrade topics;
  - grep for `is_shared` in `src/`, `config/`, `ui/sdk/src`, `ui/app`, `README.md` and `openapi.json` finds nothing.
- [x] 10.2 Write:
  - the README sections: MCP, sharing, clone, widget settings, Passport, Nuxt;
  - the CHANGELOG 3.0.0 entry and upgrade guide;
  - the `MODULES.md` note on shared API 2.0;
  - the `standards-feedback.md` rows: `atrium/components` stale, and the uuid departure;
  - the Boost skill update.
- [x] 10.3 Run `composer test` and `composer test:ui`; all green.

## Group 11: Rework 1: composer test:ui browser failures
depends on: 3, 9
files: ui/app/**, ui/sdk/src/**, ui/sdk/test/**, dist/**
criteria: 2, 3, 6, 26

- [x] 11.1 Make `composer test:ui` pass. pnpm is not on PATH: put a shim first on PATH that runs `npx -y pnpm@10.18.0 "$@"` (for example in a temp dir), then run `composer test:ui`. Two browser tests fail: (1) `ui/app/test/browser/boot.test.ts` "the boot order": the integration guard runs on every navigation, so the log has extra "guard" entries after "navigation:path:guarded" and after "mount"; the guard must run once in the boot order the test expects (or, if repeat runs are correct, the test must say why). (2) `ui/app/test/browser/shell.test.ts` "renders the settings screen, a card per panel": `getByTestId('atrium-settings-demo')` resolves to a hidden `<a aria-label="Shop settings">` link, so the settings card is never visible. Rebuild `dist/` if the app changes.
- [x] 11.2 Run `composer test` and `composer test:ui`; all green.
