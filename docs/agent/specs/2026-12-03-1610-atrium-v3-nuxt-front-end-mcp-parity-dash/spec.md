# Atrium v3: Nuxt front end, MCP parity, dashboard sharing

## Goal

Atrium v3.0.0 does four things:
- Rebuilds the prebuilt front end on Nuxt 4. It is still served by one Blade page, so hosts install and go without Node, and suite modules keep loading unchanged.
- Gives every JSON API route an MCP tool.
- Replaces the all-or-nothing `is_shared` with audience-based sharing and global dashboards.
- Adds dashboard cloning and validated widget settings.

## Acceptance criteria

### Front end on Nuxt (one Blade page)

1. **Spike, first and blocking.**
   - A test module built against the v2.0.0 SDK, and not rebuilt, loads in the Nuxt-built app. The required proof is a fixture module built at v2.0.0 and committed as a built artifact (the staged workbench module is an optional extra).
   - The runner is Vitest in browser mode (or Playwright), run by `composer test:ui`. The test stays in the suite after the spike passes, as a regression test.
   - In that app it registers a route, a widget and a screen extension.
   - It resolves `vue`, `pinia` and `vue-router` to the same instances as the app: `getCurrentInstance()?.appContext.app` is Atrium's app, and `useRouter()` is Atrium's router, the module's `useStore()` returns the same Pinia store object as the app's, and the module's `vue` is the app's `vue` (`module.Vue === app Vue`).
   - If this cannot be made to pass, the job stops with `needs-decision`. It does not fall back to Vite or to Nuxt layers.
2. **Built with Nuxt.** `ui/app` is a Nuxt 4 app with `ssr: false`, Nuxt UI 4 as a Nuxt module and Pinia.
   - `pnpm -C ui build` writes the prebuilt files to the committed `dist/`.
   - `ui/app/vite.config.ts` and the plain Vue entry `ui/app/src/main.ts` are gone.
3. **`dist/build.json` keeps the v2 shape.**
   - `entry.script`, `entry.styles`, and `imports` with exactly the eight D-082 specifiers.
   - Each specifier maps to a file in `dist/` that is an entry of the Nuxt client build with its exports preserved.
   - A test reads `dist/build.json` and checks: the specifier keys equal the D-082 list exactly; every mapped file exists; `entry.script` and `entry.styles` exist; each file's exports (imported in Node, or parsed from the ESM source) include the v2 export names held in a committed fixture snapshot.
4. **One page, still the only view.**
   - `resources/views/app.blade.php` remains the only view Atrium renders, served at `atrium.app`.
   - It outputs, in order:
     - the colour-mode script and the `window.Atrium` queue;
     - Nuxt's runtime config (`window.__NUXT__`), with `app.baseURL` equal to `client_path` and `buildAssetsDir`/`cdnURL` resolving to the `atrium.assets` route;
     - the import map and the stylesheets;
     - the boot JSON;
     - the module scripts;
     - Nuxt's entry, last.
   - Every script carries the CSP nonce.
   - The ArchTest one-view rule still passes.
5. **Plug and play.** No host step needs Node.
   - A Testbench app with only `composer require` serves the page.
   - Every asset the page references answers 200 from `atrium.assets`.
   - Asset serving still works without a public symlink (D-081).
6. **Boot order kept (D-082).**
   - Module scripts declare themselves before Nuxt's entry runs.
   - A Nuxt client plugin then runs `installAtriumModules` before the router's first navigation.
   - Then the integration guard is added, then the first navigation, then mount.
   - A module whose integration is inactive is skipped, and one that throws is reported with `console.error` and a boot-state flag, then skipped; the other modules still load.
   - A browser-layer test (Nuxt test-utils or the spike's browser runner) records an ordered event log and asserts this order and the skip behaviour. Vitest under happy-dom cannot see plugin ordering.
7. **The look and the module API do not change.**
   - What is checked is the data-testids of the v2 shell, dashboard, settings and screen pages, which are unchanged (the existing Vitest suites pass against the Nuxt app), and the route names, which a snapshot of route names holds (`impex-runs-run` and the like).
   - A feature test requests a deep link under `client_path` and gets the Blade page with a 200.
   - `ATRIUM_SHARED_API` stays at major `1`.
8. **The Node gate covers it.** `composer test:ui` runs:
   - the Nuxt typecheck and build, and Vitest;
   - the consumer build: a module built and tested against the packed SDK;
   - a check that `dist/` matches a fresh build: the build is rebuilt into a temp dir, and a recursive diff of file names and contents must be empty. Any difference fails. The build must be deterministic (pinned Node and pnpm, lockfile, fixed asset naming).
   - a check that the hashes in `dist/build.json` match the files, and that asset URLs are content-hashed or versioned.

   All of it passes. The dist-matches-fresh-build check is also a required CI status.

### MCP parity

9. **Dependency and config.**
   - `laravel/mcp` is in `require`.
   - The config section `atrium.mcp` has `enabled` (default `false`, boolean-coerced), `path` (default `mcp/atrium`) and `middleware` (default `['auth', Authorize::class]`).
   - When `enabled === true`, the `AtriumServer` web MCP route is registered as `atrium.mcp`; otherwise it is not registered.
10. **Parity.** Every route named `atrium.*` in the API group has exactly one tool, named after the route with dots as dashes. This includes the existing 14 routes and the new clone and share routes.
    - `RefactorCircus\Atrium\Testing\Parity::check()` returns `['missing' => list<string>, 'stray' => list<string>]` and does not throw.
    - `tests/Feature/Mcp/ParityTest.php` enables `atrium.mcp.enabled` and asserts both lists are empty. A negative test proves the check reports a deliberately missing tool and a stray tool.
    - `atrium.app`, `atrium.assets` and `atrium.mcp` are excluded, through a constant exclusion list.
11. **Shared behavior.** Each tool works like its route:
    - It calls the same action or service as the controller and validates with the same Data `rules()`.
    - It authorizes through the same policy, gate and `Authorize` checks.
    - It returns the same resource payload via `Response::structured`, with an `outputSchema` built from the resource's `schema()`.
    - Routes with no JsonResource (shell, search, settings, screens) return their existing payload array as structured content, with no `outputSchema`, because there is no `schema()` to build one from.
    - A tool test per domain proves the same success payload and the same denials. For a denial, the MCP error stands in for a 403, 404 or 422, and the version conflict stands in for a 409.
12. **Annotations.** Read tools are marked `#[IsReadOnly]`. `destroy` and unshare tools are marked `#[IsDestructive]`. `update`, `layout` and the default route's tool are marked `#[IsIdempotent]`; the default route's tool carries both `#[IsReadOnly]` and `#[IsIdempotent]` because it is a read route.
    - Clone, `shares.store` and any other tool not named here carry no annotation, except that a read route's tool is always `#[IsReadOnly]`.
    - A Pest reflection test holds an explicit table, tool by tool, and checks the attributes.
13. **OpenAPI and docs.** `openapi.json` and the SDK `schema.d.ts` are regenerated for the new routes and fields; `OpenApiTest` passes and fails on a stale file (it compares against the generator output). The README documents the MCP server; a docs test checks that it contains the config key `atrium.mcp` and the route path.

### Sharing and global dashboards

14. **Migration.** The v3 migration:
    - creates `atrium.tables.dashboard_shares` with id, `uuid`, `dashboard_id` FK cascade, the `audience_type`/`audience_id` morph, `permission`, and timestamps;
    - makes `(dashboard_id, audience_type, audience_id)` unique;
    - adds `is_global` (boolean, default false) to dashboards;
    - **deletes** every dashboard with `is_shared = true`, along with its placements;
    - drops `is_shared`.

    Steps run in this order: create the shares table and add `is_global`; then delete placements explicitly (not relying on an FK cascade) and then dashboards, in a transaction; then drop `is_shared`. The deleted count is written to the migration output. The migration lives in `database/migrations`, outside the grepped paths of AC 15.
    - The shares table has an index on `(audience_type, audience_id)` as well as the unique one, and `audience_id` is a string column so uuid and ulid keys work.
    - Deleting an audience model removes its shares (a `deleting` hook, or a prune command; the choice is documented).

    `down()` re-adds `is_shared` (default false) and drops the shares table and `is_global`; deleted rows are not restored. The migration runs on renamed tables.
15. **No `is_shared` left.** It is gone from:
    - the model, Data, actions, policy, `DashboardManager`, resources and `openapi.json`;
    - the SDK types and the README.

    A test greps `src/`, `config/`, `ui/sdk/src`, `ui/app`, `README.md` and `openapi.json` for `is_shared` and expects no match. The migration and the test file are outside the grepped paths.
16. **Audiences.**
    - `atrium.audiences.types` maps aliases to model classes; the default is `['user' => <auth provider model>]`.
    - `RefactorCircus\Atrium\Contracts\ResolvesAudiences` returns a user's audiences as `[alias => list<key>]`. It is bound in `register()` to `atrium.audiences.resolver`; the default `UserAudienceResolver` returns only the user.
    - The audiences of the current user are memoized in a scoped service. A test asserts the binding is scoped, not a singleton; that the resolver is called once for N policy checks in one request; and that a new scope (as under Octane) calls it again.
    - A host whose auth provider is not Eloquent, or that has no default model, gets a clear exception message at boot or first use.
    - A test with a fixture Team resolver shows team shares applying.
17. **Visibility and permission.** A user can view a dashboard they own, a global dashboard, or one shared with any of their audiences.
    - A user may edit (update, change the layout, change the placement settings) if they own the dashboard, or if any of their shares gives `edit`. The strongest permission wins.
    - Only the owner may delete, share or unshare.
    - A dashboard the user cannot view answers 404 on HTTP and not-found on MCP.
    - Widget resolution and the integration guard run as the viewing actor, not the owner. A placement for a widget the viewer cannot use is hidden or returns a denied payload. A test covers a viewer on a shared dashboard.
18. **Global dashboards.**
    - Creating, updating, deleting or changing the layout of a global dashboard needs the Gate ability named by `atrium.abilities.manage_global_dashboards` (default `manageAtriumGlobalDashboards`). With the ability undefined, the answer is deny.
    - Global dashboards have `owner = null`.
    - Global dashboards cannot be shared; they are already visible to everyone.
19. **Share endpoints.**
    - `atrium.dashboards.shares.index` (GET), `.store` (POST `{audience_type, audience_id, permission}`) and `.destroy` (DELETE by share uuid).
    - Store upserts the permission on the `(dashboard, audience)` pair.
    - A new pair answers 201 and an upsert of an existing pair answers 200, with no duplicate row.
    - **Field-keyed 422s:**
      - an unknown alias: `audience_type`;
      - an `audience_id` with no matching audience model: `audience_id`;
      - sharing with yourself as the user audience: `audience_id`;
      - sharing a global dashboard: `dashboard`;
      - an invalid `permission` value: `permission`.
    - The existence check on `audience_id` lets an owner probe which ids exist. This is accepted.
    - `DashboardShareResource` sends `uuid`, `audience_type` (alias), `audience_id`, `audience_label` and `permission`.
20. **Dashboard payload.** `DashboardResource` (and its `schema()`) gains:
    - `is_global`;
    - `owned`, a boolean for the current user;
    - `permission`, one of `owner`, `edit` or `view`.
21. **Default dashboard.** `atrium.dashboards.default` and `DashboardManager::current()` return:
    - the user's own `is_default` dashboard;
    - else the first global by `sort`, then name;
    - else the first visible dashboard, ordered by `sort`, `name`, then `id`.

    A table-driven test covers the three tiers and the no-dashboards case (404 on HTTP, null from the manager).

    `is_default` stays per owner and cannot be set on global dashboards.
22. **Events.** `DashboardShareModel` fires `{Entity}{Hook}Event`s for every Eloquent hook. The share, unshare and clone actions fire starting and finished action events, as the other actions do.

### Clone

23. **Clone endpoint.** `atrium.dashboards.clone` (POST `dashboards/{dashboard:slug}/clone`, optional `{name}`) copies a dashboard the user can view.
    - The copy is owned by the actor, is not global or default, and gets a new slug, uuids and `version = 1`.
    - It copies every placement, settings included, in one transaction. Placements of uninstalled widgets are copied unchanged (D-006).
    - Shares are not copied.
    - The name defaults to `"{name} (copy)"`.
    - The default name is truncated to the name's max length from the Data rules.
    - It returns 201 with the new `DashboardResource`.
    - Tests: a failing placement copy rolls back the whole clone; cloning a global dashboard gives an owned, non-global, non-default copy.
    - A dashboard the user cannot see is not found.

### Widget settings

24. **Definition API.** `WidgetDefinition::settings(array $rules)` takes Laravel validation rules keyed by setting, and `defaults(array $defaults)` takes default values. Both are optional.
    - With no `settings()` call, any array is accepted, as in v2.
    - `atrium.widgets.index` sends `defaults` per widget, plus the setting keys with whether each is required.
25. **Validation.** On layout save, a placement's `settings`, merged over the widget's defaults, are validated against its widget's rules.
    - Failures are field-keyed `widgets.{i}.settings.{key}` (422). On MCP, the same message comes back as a validation error.
    - Placements of uninstalled widgets keep their stored settings unchecked (D-006).
    - Stored settings, and resolved widget data, see defaults merged in.
26. **Front end.**
    - The share dialog (from the dashboard switcher, for owners) lists, adds and removes shares.
    - Clone sits in the switcher for any visible dashboard.
    - A settings form opens per placement in edit mode for widgets with settings.
    - All of these use deck components. The data-testids are `share-dialog`, `share-add`, `share-remove`, `dashboard-clone` and `widget-settings-form`.
    - Vitest cases: the owner sees share and a non-owner does not; the settings form shows server field errors on a 422; widgets without settings show no form.
    - New strings go through the existing i18n catalogue (the SDK's `atriumI18n()`).

### Release

27. **Upgrade guide.** The CHANGELOG has a 3.0.0 entry and an upgrade guide covering:
    - the Nuxt build, with modules unchanged;
    - `is_shared` removed and its rows deleted by the migration;
    - the new config sections and the Gate ability;
    - the MCP server, opt-in.

    A docs test checks the CHANGELOG has a `3.0.0` heading and the four topics.
28. **Gates pass.**
    - `composer test`: Pest, PHPStan, Pint and type coverage at 100%.
    - `composer test:ui`.
    - `standards-feedback.md` records `atrium/components` as stale.

## Design

### Front end

**The Nuxt app**
- `ui/app` becomes a Nuxt 4 app: `nuxt.config.ts` with `ssr: false`, `modules: ['@nuxt/ui', '@pinia/nuxt']`, and i18n through the SDK's `atriumI18n()` installed in a plugin.
- `pages/`, `layouts/` and the `App.vue` content move into Nuxt conventions. Route names are kept, explicitly via `definePageMeta({ name })` where they differ.

**The shared entries**
- A `vite:extendConfig` hook, client only, adds the eight `src/shared/*.ts` re-export files as rollup inputs, with `preserveEntrySignatures: 'exports-only'`.
- Each one imports from the same module ids Nuxt resolves (`vue`, `#app`-free), so Rollup dedupes into one instance.
- `@refactor-circus/atrium/ui` re-exports Nuxt UI's components as compiled within the Nuxt build.
- A build hook (`nitro`-free, `build:done` or a Vite plugin `writeBundle`) reads the Vite manifest and writes `dist/build.json` and `ui/sdk/css/core-classes.css`, as `pageManifest` does today.

**Pinia and the router**
- The SDK's store and `setAtriumApp(app, router)` get Nuxt's `nuxtApp.vueApp` and `useRouter()` in a client plugin. `installAtriumModules(app, router)` runs there, awaited, before `router.isReady()`.
- `createWebHistory(boot.client_path)` becomes Nuxt's `app.baseURL`, set at runtime from `window.__NUXT__.config.app.baseURL`, which Blade writes.

**The Blade page**
- The `<div id="__nuxt">` mount point replaces `#atrium`. The SDK's `watchFieldRows` target updates to match.
- **What changes in PHP.** The Frontend domain adds the Nuxt runtime config to the view data. `FrontendAssets` keeps serving `dist/` under `atrium.assets` with versioned paths.
- **`buildAssetsDir` and the asset route.** `buildAssetsDir` is the asset route's path segment for owner `atrium`. Nuxt's lazy chunks therefore resolve through `atrium.assets`.

### PHP

**MCP domain**
- `src/Domains/Mcp/`:
  - `McpServiceProvider` registers the route from config with a strict `=== true` check;
  - `AtriumServer` holds the `TOOLS` list;
  - `Tools/AtriumTool` is the base: actor, `Authorize` gate, slug lookup through `DashboardManager::findVisible`, `Data::rules()` validation, not-found mapping;
  - one `Tools/{Route}Tool` per route, for example `DashboardsLayoutTool` for `atrium-dashboards-layout`.
- `src/Testing/Parity.php` compares routes and tools.
- The tools call the same actions and services the controllers use, so no behavior lives in a tool. Domains do not import the Mcp domain; the Mcp domain imports the domains' actions, Data and resources, as Http does.

**Dashboard domain**
- **New classes:**
  - `Models/DashboardShareModel`, morph alias `atrium.dashboard_share`;
  - `Enums/SharePermission` (`view`, `edit`);
  - `Contracts/ResolvesAudiences` (top-level `src/Contracts`);
  - `Support/UserAudienceResolver` and `Services/Audiences` (scoped);
  - `Data/ShareDashboardData`, `Data/CloneDashboardData`;
  - `Actions/ShareDashboardAction`, `UnshareDashboardAction`, `CloneDashboardAction`;
  - `Http/Controllers/DashboardShareController` and `DashboardCloneController`, with their requests;
  - `Resources/DashboardShareResource`.
- **Existing classes:**
  - `DashboardModel::scopeVisibleTo` becomes `owner OR is_global OR shared with audiences`;
  - `DashboardPolicy` gains `share`, `manageGlobal` and the edit-through-share logic;
  - `DashboardManager::abilities()` reports `share` and `clone`.
- **Widget settings.**
  - `WidgetPlacementData::rules()` stays structural.
  - `SaveDashboardLayoutAction` guards settings per placement with `WidgetDefinition::validateSettings()`, throwing field-keyed `ValidationException`s inside the transaction (`actions/domain-guards`).
  - Defaults are merged in `WidgetDefinition::settingsFor(array $stored)`.

**Config**
- New sections, each with its banner:
  - `atrium.mcp`;
  - `atrium.audiences` (`types`, `resolver`);
  - `atrium.abilities.manage_global_dashboards`.
- New table entry: `atrium.tables.dashboard_shares`.

### Departures from standards

- **`atrium/components`** describes Blade `x-atrium` components, which v2 removed. It is recorded in `standards-feedback.md`, not followed.
- None otherwise.

## Out of scope

- Archiving the Headless package.
- Changes to the suite packages or their modules. They must keep working unchanged.
- Per-widget CRUD endpoints: full-layout save stays (D-006, D-008).
- Sharing a dashboard with external or guest links.
- A share audience picker richer than a type select plus an id or search field. Hosts with richer audiences supply a resolver.
- MCP resources or prompts (tools only), and MCP OAuth/Passport authentication beyond the configurable middleware.
- New SDK or module-facing APIs for sharing or clone.
- A share-permission edit UI beyond upsert through add.
- Converting or notifying owners whose `is_shared` dashboards are deleted.
- SSR and a Nuxt server (Nitro). The app is client-only.

## Risks and open questions

- **The spike (AC 1)** may fail: D-079 judged Nuxt unable to do this. It is gated first.
- **Nuxt's runtime config and asset paths.** These must be set per request by Blade, not baked in at build, so one `dist/` serves any `client_path` or asset prefix. It needs Nuxt's `app.cdnURL`/`buildAssetsDir` to be read at runtime from `window.__NUXT__`. Verify this in the spike.
- **The deletion is irreversible.** The migration deletes `is_shared` dashboards (user decision). The upgrade guide warns hosts to back up or clone first, as a prominent step. DDL is not transactional on MySQL, so the step order in AC 14 limits what a failure leaves behind.
- **`laravel/mcp` becomes a hard dependency.** Alternatively it goes behind `class_exists()` and `suggest`. `architecture/dependencies` prefers optional for integrations, but MCP parity is a core promise here.
- **Audience labels** (`audience_label`) need a convention: a `name` attribute, else `{alias} #{id}`.
- **Bundle size.** Nuxt's runtime adds weight over plain Vue. Measure it in the spike.

## Addendum 2026-12-03 (spec review decisions)

Answers in `decisions.md` D-001 to D-013 override anything above that conflicts. Scope changes:

- **Shared API 2.x (D-009).**
  - Suite modules no longer load unchanged: `ATRIUM_SHARED_API` moves to 2.0.
  - AC 1, AC 7 and the "modules unchanged" goal now mean a module built against the v3 SDK.
  - Rebuilding the seven suite modules is out of scope here; each needs its own spec.
- **Passport OAuth (D-008).**
  - `laravel/passport` joins `require`.
  - Both the API and MCP default to the `auth:api` guard.
  - With MCP enabled, the OAuth routes are registered.
  - The Blade page attaches `CreateFreshApiToken`.
  - The upgrade guide covers `passport:install`.
- **Dashboards by uuid (D-006).** Routes, inputs and payloads use `uuid`, not `slug`.
- **Typed share labels (D-003).** Shares store a required `label`, and an update-share route and tool are added.
- **Migration (D-005).** The migration also deletes ownerless dashboards.
- **`is_global` (D-001).** It is writable on update, with the side effects on owner and shares described in D-001.
