# References

## Headless package (sibling; standalone; to be archived after this job)

`/Users/jay/Projects/packages/Headless`. It is not a git repo: read it, never change it.

### Sharing

**Files:**
- `src/Models/DashboardShare.php`
- `src/Enums/SharePermission.php`
- `src/Contracts/ResolvesAudiences.php`
- `src/Support/UserAudienceResolver.php`
- `src/Support/Audiences.php` (scoped memo)
- `src/Policies/DashboardPolicy.php`
- `src/Actions/Dashboards/ShareDashboard.php`, `UnshareDashboard.php`
- `src/Data/ShareData.php`
- `src/Http/Controllers/DashboardShareController.php`, `src/Http/Resources/ShareResource.php`
- `database/migrations/2026_11_23_000000_create_headless_dashboard_tables.php` (the shares table, unique on dashboard plus audience)
- `tests/Feature/Api/SharingTest.php`
- fixtures `tests/Fixtures/Team.php`, `TeamAudienceResolver.php`

**What to borrow:**
- **Audience types.** `audiences.types` maps aliases to model classes; the resolver returns the user's audiences as alias and key pairs.
- **Permission.** The strongest permission among a user's audiences wins; `DashboardShare::constrainToAudiences()` builds the query.
- **Lookups.**
  - `Dashboard::scopeSharedWith`, `findVisibleOrFail` and `resolveRouteBinding` return 404 for a dashboard the user cannot view.
  - **Adapt:** Atrium binds by slug and uses `{Entity}Model` naming.
- **Global dashboards.** The `abilities.manage_global_dashboards` Gate ability and `DashboardPolicy::createGlobal`.

### Clone

**Files:**
- `src/Actions/Dashboards/CloneDashboard.php`
- `src/Data/CloneDashboardData.php`
- the `clone` method in `src/Http/Controllers/DashboardController.php`

**What to borrow:**
- Copy the dashboard row and every placement in one transaction; the new owner is the actor.
- The name defaults to "{name} (copy)".
- Shares are not copied.

### Widget settings

**File:** `src/Definitions/Widget.php`: `settings(rules)`, `defaults()` and `validateSettings()`, plus `src/Support/ScalarValue.php`.

**What to borrow:**
- Rules are Laravel validation rules keyed by setting.
- Defaults are merged before validation.
- Errors are field-keyed under the placement's index.

### MCP parity

**Files:**
- `src/Mcp/HeadlessServer.php` (a `TOOLS` constant; `boot()` merges in plugin tools)
- `src/Mcp/Tools/HeadlessTool.php` (base class: `run()`, not-found mapping, actor and dashboard lookup, validation)
- `src/Mcp/Tools/*Tool.php`
- `src/Testing/Parity.php`
- `tests/Feature/Mcp/ParityTest.php`

**What to borrow:**
- One tool per route, named after the route with dots as dashes.
- Each tool:
  - runs the same order as the controller: find, authorize, validate, act;
  - returns the same JsonResource through `Response::structured`;
  - carries the annotations `#[IsReadOnly]`, `#[IsDestructive]` and `#[IsIdempotent]`.
- `Parity::check()` diffs the route names against the tool names.
- `HeadlessServer::actingAs()->tool()` in tests.

### Nuxt UI shell (look only; do not copy)

`nuxt/layer`. It shows that Nuxt 4 with Nuxt UI 4, `grid-layout-plus` and a client-only SPA work together.

**Caveats:**
- It is a Nuxt layer the host builds, not a prebuilt app, so it does not solve the import-map problem.
- `nuxt/.gitignore` needed `!*` because the workspace's root `.gitignore` is `*` and Tailwind honours it. Watch for the same thing if `ui/` builds from inside a worktree.

## This package (Atrium v2.0.0, main c0c0ebe)

### The page and the front end

**Files:**
- `resources/views/app.blade.php` (the one page: import map, boot JSON, module scripts, entry last, CSP nonce)
- `src/Domains/Frontend/` (`ShowAppRequest`, asset serving: D-081)
- `ui/app/vite.config.ts`:
  - each shared specifier is a rollup entry with `preserveEntrySignatures: 'exports-only'`;
  - `build.json` is written with `entry` and `imports`;
  - `core-classes.css` is written (D-084).
- `ui/app/src/main.ts`:
  - boot order: modules declared, `installAtriumModules`, the integration guard, mount;
  - `ui/app/src/shared/*.ts` holds the re-export entries.

**What to borrow:**
- **The contract.** The Nuxt build must produce the same `build.json` shape (entry script and styles, plus `imports`) so `app.blade.php` and the Frontend domain change as little as possible.
- **Nuxt's client build.** Add the shared entries via the `vite:extendConfig` hook (client only).
- **Boot.** Run `installAtriumModules` in a Nuxt client plugin before the router's first navigation.

### The SDK and module contract

**Files:**
- `ui/sdk` (`@refactor-circus/atrium`: `registry.ts`, `runtime/`, `composables/`, `components/`, `vite/` preset, `shared.mjs` with `ATRIUM_SHARED_API`)
- `MODULES.md`
- `ui/workbench` (the workbench's own module)

**Constraint:** a module built against `ATRIUM_SHARED_API` 1.x must load unchanged. The consumer build check (`ui/scripts/check-consumer.mjs`) is the test.

### Dashboard domain

**Files:**
- `src/Domains/Dashboard/` (Models, Actions, Data, Policies, Services/DashboardManager, Http, routes.php)
- `database/migrations/2026_11_22_000000_add_uuid_and_version_to_atrium_dashboards.php` (chunked backfill, configurable tables: the pattern for the new migration)

**`is_shared` is used in:**
- `DashboardModel`, `DashboardPolicy`, `CreateDashboardAction`, `CreateDashboardData`, `DashboardManager`
- the create-dashboards migration
- `README.md`
- tests: `PolicyTest`, `EventsTest`, `DashboardPersistenceTest`, `WidgetRegistryTest`, and in `Api/`: `WidgetApiTest`, `DashboardLayoutApiTest`, `DashboardApiTest`, `AuthApiTest`

### Widgets

**Files:**
- `src/Domains/Widgets/Data/WidgetDefinition.php` (make, label, description, icon, component, defaultSize, minSize, lazy, resolve, authorize)
- `src/Domains/Dashboard/Data/WidgetPlacementData.php` (`settings` is an untyped array today)

### API routes for MCP parity (14)

- **Settings:** `atrium.settings.index`, `atrium.settings.show`
- **Shell and search:** `atrium.shell`, `atrium.search`
- **Dashboards:**
  - `atrium.dashboards.default`, `.index`, `.store`, `.show`, `.update`, `.destroy`, `.layout`
  - `atrium.dashboards.widgets.show`
- **Screens and widgets:** `atrium.screens.show`, `atrium.widgets.index`

The new shares and clone routes add to these.

### OpenAPI

**Files:** `openapi.json`, `composer openapi:export`, `pnpm -C ui generate:client`, `tests/Feature/OpenApiTest.php`

**Constraint:** new routes and the removed `is_shared` must appear in both files, regenerated.

## Prior decisions to respect or revisit

Each is in `docs/agent/specs/2026-11-22-1823-atrium-v2-headless/decisions.md`.

**Respect:**
- **D-006 and D-008:** full-layout save and the 409 version guard.
- **D-077 and D-078:** the look.
- **D-081:** asset serving on Octane and Vapor.
- **D-082:** the module contract.
- **D-084:** core classes.
- **D-093:** modules compose Nuxt UI.

**Revisit:** D-079's Vue-and-Vite choice only. Its one-Blade-page part stays.
