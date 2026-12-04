# Atrium v3: Nuxt front end, MCP parity, dashboard sharing — Shaping Notes

## Scope

A breaking release, **v3.0.0**, of this package only, with an upgrade guide in the CHANGELOG. Five parts:

1. **Nuxt front end, still one Blade page.** Replace the plain Vue 3 + Vite app in `ui/app` (D-079) with a Nuxt 4 SPA (`ssr: false`).
   - **Still plug and play.**
     - The app is prebuilt into the committed `dist/`.
     - It is served by the single Blade view `resources/views/app.blade.php` under `atrium.client_path`.
     - Hosts need no Node.
   - **What the Blade page emits:**
     - Nuxt's runtime config (`window.__NUXT__`, with `app.baseURL`, `buildAssetsDir` and `cdnURL` pointing at Atrium's asset route).
     - The boot JSON, the import map, and the module scripts.
     - Nuxt's entry, last.
   - **Module contract (D-082) unchanged.**
     - The import map keeps mapping exactly `vue`, `vue-router`, `pinia`, `vue-i18n`, `@vueuse/core`, `openapi-fetch`, `@refactor-circus/atrium` and `@refactor-circus/atrium/ui`.
     - Each maps to the very chunk the Nuxt app uses, one instance each.
     - So the seven suite packages' prebuilt `dist/atrium/` bundles keep working without a rebuild, and `ATRIUM_SHARED_API` stays `1.x`.
   - **Look unchanged.** Keep the command-deck look (D-077/D-078), the components and the data-testids. The SDK (`ui/sdk`) stays the module-facing package.
2. **MCP parity.**
   - Every `atrium.*` JSON API route gets a laravel/mcp tool of the same name, with dots as dashes (`atrium.dashboards.store` becomes `atrium-dashboards-store`).
   - Each tool shares its action, Data class and JsonResource with the controller, and authorizes through the same policy and gate.
   - A parity test fails when a route has no tool or a tool has no route.
   - The Blade page route (`atrium.app`) and the asset routes are not API routes and are excluded.
3. **Dashboard sharing**, ported from the standalone Headless package.
   - **Shares.** Polymorphic audiences: any model, such as users, teams or roles.
     - A config alias map lists the audience types.
     - A `ResolvesAudiences` contract, with a default user-only resolver, says which audiences a user belongs to.
     - Each share carries a `view` or `edit` permission; the strongest one across a user's audiences wins.
   - **Global dashboards.** Visible to everyone; only users passing a configurable Gate ability may create and manage them.
   - **Access** is decided by the Dashboard policy.
   - **API.** Share endpoints exist on HTTP and MCP: list, add and remove shares.
3a. **Remove `is_shared` entirely.**
   - It goes from the column, model, Data, actions, policy, `DashboardManager`, resources, OpenAPI, SDK types and docs.
   - The migration **deletes** existing `is_shared` dashboards and their placements; they are not converted (user decision).
4. **Clone.**
   - A clone action, endpoint and tool copy a dashboard the user can view into a new dashboard the user owns, placements included.
   - Clone is offered in the dashboard switcher.
5. **Widget settings validation.**
   - `WidgetDefinition` gains `settings(array $rules)` and `defaults(array $defaults)`.
   - A placement's `settings` are validated against its widget's rules, with field-keyed errors.
   - This applies on layout save and anywhere placement settings change; defaults fill in missing keys.
   - The widget catalogue (`atrium.widgets.index`) exposes the defaults, and the front end edits settings per placement.

**Out of scope:**
- Archiving the Headless package.
- Changing the suite packages: their modules must keep working as they are.
- Per-widget CRUD endpoints. v2's full-layout save with the `version` guard (D-006, D-008) stays the way to change placements.

## Decisions

- **Process:** a Ring Master spec, built by the factory in its own worktree and PR (user, 2026-12-03).
- **Runtime modules stay** (user, 2026-12-03). Nuxt must expose the shared specifiers through extra entries in its Vite client build, with entry signatures preserved.
  - D-079 said Nuxt cannot expose its runtime to scripts loaded after its build, so this is unproven.
  - **The first task group is a spike that proves it:**
    - a module built against the v2 SDK, unchanged, registers routes, widgets and an extension in the Nuxt-built app;
    - it shares the app's Vue, Pinia and router instances.
  - If the spike fails, the job stops and reports to the user; it does not fall back to Nuxt layers or keep Vite.
- **`is_shared` dashboards are deleted by the migration, not converted** (user, 2026-12-03).
- **Version:** v3.0.0, a breaking release with an upgrade guide. Covers the frontend build, the removal of `is_shared`, new tables and the new config sections.
- **Look:** keep the v2 command deck. The share dialog and clone use the same deck components, and no mockups were provided (user, 2026-12-03).
- **Standards:** all 20 matched standards apply (user, 2026-12-03). `atrium/components` still describes the removed Blade `x-atrium` components; write-spec records it as stale in `docs/agent/standards-feedback.md` rather than following it.

**Left for write-spec to settle:**
- **Identifiers.**
  - Shares are keyed by uuid; dashboards stay keyed by slug (`models/stored-identifiers`).
  - Inputs name the audience by its morph alias plus key.
- **Global versus default.** How global dashboards relate to v2's `is_default` and to the `atrium.dashboards.default` route.
- **MCP surface.**
  - A config section `atrium.mcp`: off by default, with a path and its own auth middleware.
  - How shell, search, settings and screens payloads read as structured tool output.
  - Whether `laravel/mcp` goes in `require` or behind `class_exists()` (`architecture/dependencies`).
- **Clone details.**
  - Clone copies placements and settings, not shares; the clone is private to its new owner.
  - The name defaults to "{name} (copy)".
- **Widget settings in the layout payload.**
  - How validated settings travel in the full-layout save.
  - Whether a widget that is no longer installed keeps its stored settings untouched (v2 keeps orphans, D-006).
- **The Node gate.** `composer test:nuxt` must cover the Nuxt build, typecheck, Vitest, and the consumer build of a staged suite module against the new `dist/`.

## Context

- **References:** see `references.md`.
  - The Headless package, a sibling standalone package built earlier, provides sharing, clone, widget settings and the MCP parity pattern.
  - From this package: v2's front end, its module contract and the Dashboard domain.
- **Visuals:** none. Keep the v2 command deck look.
- **Product docs:** `docs/agent/product/` is empty, so there is no mission or roadmap to align with.
- **Prior job:** `2026-11-22-1823-atrium-v2-headless`, PR #20, merged and released as v2.0.0. Its `decisions.md` holds D-001 to D-098. The relevant ones:
  - D-006, D-008: layout save and the version guard.
  - D-020: vendored clients.
  - D-077, D-078: the look.
  - D-079: the Blade page; Vite instead of Nuxt.
  - D-081: asset serving on Octane and Vapor.
  - D-082: the module contract.
  - D-084: core classes.
  - D-093: modules compose Nuxt UI.

## Standards

- **actions/actions-events:** share, unshare and clone are new write actions with event pairs; updates to existing actions keep the pattern.
- **actions/domain-guards:**
  - sharing with yourself or with an unknown audience, and cloning a dashboard you cannot view, are field-keyed validation failures;
  - so are bad widget settings.
- **architecture/configuration:** new `atrium.mcp`, `atrium.audiences` and global-dashboard ability sections, plus a `tables` entry for shares, in the one config file with banners and safe defaults.
- **architecture/container-bindings:** the `ResolvesAudiences` contract is bound in `register()`; a user's memoized audiences are scoped.
- **architecture/dependencies:** where `laravel/mcp` sits, and the rule that sharing must not import suite integrations.
- **architecture/domain-modules:** shares live in the Dashboard domain; MCP tools sit beside each domain's Http layer or in their own domain.
- **architecture/naming:** `DashboardShareModel`, `ShareDashboardAction`, `CloneDashboardAction`, `{Verb}{Entity}Request`, `{Entity}Resource`.
- **architecture/service-providers:** the MCP server and its route are registered from config with a strict `=== true` check; new publish tags for the migration.
- **atrium/domains:** the domain list, routes loaded with `loadDashboardRoutesFrom()`, and a morph alias for the share model.
- **atrium/components:** stale (Blade era). Flagged in standards-feedback rather than followed.
- **data/data-objects:** `ShareDashboardData`, `CloneDashboardData`, and widget settings inside `WidgetPlacementData`, each with static `rules()`.
- **http/authorization:** share, unshare and clone go through `DashboardPolicy`; global dashboards go through the configured Gate ability; MCP tools ask the same policy.
- **http/resources:** `DashboardShareResource`, plus `DashboardResource` gaining permission and global flags in place of `is_shared`, shared by HTTP and MCP.
- **http/routes:** new named `atrium.dashboards.shares.*` and `atrium.dashboards.clone` routes, with the parity naming convention.
- **models/lifecycle-events:** `DashboardShareModel` fires `{Entity}{Hook}Event`s like the other models.
- **models/migrations:**
  - a new migration creates the shares table and adds a global flag;
  - it deletes `is_shared` dashboards and drops the column;
  - configurable table names, a working `down()`.
- **models/models:** `DashboardShareModel` with `getTable()` from `atrium.tables` and a polymorphic audience.
- **models/stored-identifiers:** shares are referenced by uuid and dashboards by slug; audiences by morph alias plus key, never by class name.
- **testing/arch-tests:** extend ArchTest for the MCP tools and for the one-view rule.
- **testing/test-layers:**
  - behavior is tested at the action;
  - HTTP and MCP test only their wiring;
  - the parity test is the surface check;
  - Vitest covers the Nuxt app.
