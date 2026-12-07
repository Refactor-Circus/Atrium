# Decisions

## D-001: Can a dashboard's `is_global` flag be changed after creation, and who can set it?
- Choice: Settable on create and update by users with the manage-global ability; toggling to global sets owner to null and drops shares, and toggling back assigns the actor as owner.
- Rationale: User chose "Toggleable on update".
- Date: 2026-12-03
- Raised by: spec review (scope)

## D-002: Is `laravel/mcp` a hard `require` or optional?
- Choice: Hard `require`.
- Rationale: MCP parity is a core promise (user chose the recommendation).
- Date: 2026-12-03
- Raised by: spec review (scope, risk)

## D-003: How is a share's display label set?
- Choice: The label is typed by whoever creates the share: a required `label` string stored on the share, editable later (an update-share endpoint and tool). Never derived from the audience model. `audience_label` in the resource becomes `label`.
- Rationale: User: "dashboard should be given a label, not auto generated", then confirmed "Yes, label typed on share".
- Date: 2026-12-03
- Raised by: spec review (scope, risk)

## D-004: Are widget setting defaults persisted on layout save or merged only on read?
- Choice: Merge at read time only; stored settings stay exactly as submitted.
- Rationale: User chose the recommendation, so later default changes reach existing placements.
- Date: 2026-12-03
- Raised by: spec review (risk, testability)

## D-005: What happens to v2 rows with owner NULL and is_shared = false during the v3 migration?
- Choice: Delete them, like the is_shared rows (with their placements).
- Rationale: User: "delete them, no one is using the package yet".
- Date: 2026-12-03
- Raised by: spec review (risk)

## D-006: How are dashboards addressed now that owned, global and shared dashboards share one lookup?
- Choice: Bind by uuid instead of slug: routes become `dashboards/{dashboard:uuid}`, inputs and payloads reference dashboards by `uuid`. The slug column is dropped unless something else still needs it (write-spec decides). A deliberate departure from models/stored-identifiers' slug preference, recorded in standards-feedback.md.
- Rationale: User chose "Bind by uuid" (no consumers yet, per D-005).
- Date: 2026-12-03
- Raised by: spec review (risk)

## D-007: What does layout-save settings validation check?
- Choice: Every placement on every save (settings merged over defaults), except placements of uninstalled widgets, which keep their stored settings unchecked (D-006 of v2).
- Rationale: User chose "Every placement".
- Date: 2026-12-03
- Raised by: spec review (risk)

## D-008: What auth do the MCP route and the API use by default?
- Choice: OAuth via Laravel Passport. `laravel/passport` is required. When MCP is enabled Atrium registers laravel/mcp's Passport OAuth routes (`Mcp::oauthRoutes()`); `atrium.mcp.middleware` defaults to `['auth:api', Authorize::class]`. Atrium's JSON API (`atrium.routes.middleware`) also defaults to the Passport guard `auth:api`, and the Blade page adds Passport's `CreateFreshApiToken` so the served SPA authenticates with the Passport cookie. Hosts run `passport:install`. The same move for the other suite packages is their own specs, not this one.
- Rationale: User: "everything, all auth should be oauth (passport) across all packages. oauth has become the standard for mcp"; then chose "Require laravel/passport".
- Date: 2026-12-03
- Raised by: spec review (risk)

## D-009: Does removing is_shared (and the v3 changes) bump ATRIUM_SHARED_API?
- Choice: Bump to 2.x. Every suite module must rebuild against the v3 SDK; a module built for 1.x is refused (existing rule). AC 1's spike proves a module built against the v3 SDK shares the Nuxt app's instances; rebuilding the seven suite modules is their own specs.
- Rationale: User chose "Bump to 2.x".
- Date: 2026-12-03
- Raised by: spec review (risk)

## D-010: How is the spike recorded?
- Choice: A committed browser-level test (Playwright or Vitest browser mode) with a fixture module built against the SDK, kept in `composer test:ui` as a regression test.
- Rationale: User chose the recommendation.
- Date: 2026-12-03
- Raised by: spec review (testability)

## D-011: How do MCP tools report errors?
- Choice: A fixed mapping in `AtriumTool`: an isError response with a stable code (`forbidden`, `not_found`, `validation`, `conflict`) plus a message; validation errors keyed by field.
- Rationale: User chose the recommendation.
- Date: 2026-12-03
- Raised by: spec review (testability)

## D-012: Shape of the widget catalogue's settings metadata?
- Choice: `defaults` as an object per widget, plus `settings: [{key, required}]` listing the rule keys.
- Rationale: User chose the recommendation.
- Date: 2026-12-03
- Raised by: spec review (testability)

## D-013: Is the Nuxt build's size enforced?
- Choice: Yes: `composer test:ui` fails when the entry JS exceeds 1.5x the v2.0.0 `dist/` entry.
- Rationale: User chose the recommendation.
- Date: 2026-12-03
- Raised by: spec review (testability)

## D-014: When `shares.store` is called for an existing (dashboard, audience) pair, does the upsert also overwrite the stored `label`?
- Choice: Yes: store upserts both permission and label, and the update route exists for editing one share by uuid.
- Rationale: User chose the recommendation.
- Date: 2026-12-03
- Raised by: spec review (recheck)

## D-015: What should the `atrium.routes.middleware` default be under v3?
- Choice: `['api', 'auth:api', Authorize::class]`. The `api` group supplies SubstituteBindings for `{dashboard:uuid}`, then Passport's guard, with Authorize (the `viewAtrium` gate) last. Group 4 makes the change, and its file list gains the tests that assert the old `['web', 'auth', Authorize::class]` stack: `tests/Feature/Api/RoutesApiTest.php`, `tests/Feature/PluginRoutesTest.php`, `tests/Feature/ConfigTest.php`, plus `config/atrium.php` and an `api` Passport guard in `tests/TestCase.php`. `AuthApiTest` (group 5) and `DocsTest` (group 10) follow it in their own groups.
- Rationale: User chose the recommendation. The spec's literal `['auth:api']` would drop the viewAtrium gate and implicit binding from every API route; AC 11 needs MCP and HTTP to authorize alike.
- Date: 2026-12-03
- Raised by: build (group 2)

## D-016: Where do the AC 26 share dialog, clone action and per-placement widget settings form live?
- Choice: Internal, unexported SDK components (`ui/sdk/src/components/AtriumShareDialog.vue`, `AtriumWidgetSettingsForm.vue`), used directly by `AtriumDashboardPage` (share and clone in the switcher) and `AtriumDashboardGrid` (a settings button per placement in edit mode, with 422 `widgets.{i}.settings.{key}` errors routed to the form), plus share and clone calls in `useAtriumDashboard`. No new exports or slots. Vitest cases go in `ui/sdk/test`. Group 9's file list widens to those SDK files; `ui/app/app/components` is not used.
- Rationale: User chose the recommendation; keeps the spec's "no new module-facing APIs" boundary.
- Date: 2026-12-03
- Raised by: build (group 9)

## D-017: Record the hard laravel/mcp and laravel/passport requires as a standards departure?
- Choice: Add a standards-feedback.md row for the hard `laravel/mcp` and `laravel/passport` requires, citing D-002 and D-008.
- Rationale: User chose the recommendation; the workspace rule asks for a row whenever work breaks a standard.
- Date: 2026-12-03
- Raised by: review round 1 (standards)

## D-018: Ship as Atrium v3.0.0 or keep it on the v2 line?
- Choice: Relabel only, as v2.1.0. The code is unchanged; the CHANGELOG entry, upgrade guide ("Upgrading from v2.0"), SDK pin (`#v2.1.0`), MCP server version, docs, Boost skill and tests say v2.1.0 / Atrium 2.1, and the migration is renamed `2026_12_03_000000_add_atrium_dashboard_sharing` (unreleased, so no host has run it). The breaking changes stay (shared API 2.0, hard Passport and MCP requires, `is_shared` removed and its dashboards deleted, uuid binding) and are documented in the upgrade guide.
- Rationale: User: "i dont want this to be atrium v3, want it to stay part of v2". Offered a non-breaking rework instead; user chose relabel only, accepting that a `^2.0` constraint picks up the breaking changes.
- Date: 2026-12-04
- Raised by: user (in review)

## D-019: Should Atrium declare its own permissions for a role store to seed and grant, and make its access defaults resolve through them?
- Choice: Full permission set per package. `AtriumAbilities` declares `atrium.view` (granted to `admin` and `member`) and `atrium.dashboards.manage-global` (granted to no default role) in Keystone's `Abilities` from `AtriumServiceProvider::boot()`. `atrium.gate` defaults to `atrium.view` and `atrium.abilities.manage_global_dashboards` to `atrium.dashboards.manage-global`, each asked of the Gate when the app defines it there, otherwise of the bound `Permissions`; the `viewAtrium` and `manageAtriumGlobalDashboards` gates still grant them while an app defines them. An installed role store has the final word over the `AtriumUser`/`local` fallback (D-086). Personal dashboards stay decided by ownership and shares, behind `atrium.view`; settings panels, widgets, nav items and screen extensions keep the authorization their declaring package gives them. Documented in the v2.1.0 upgrade guide ("Permissions") and the README's "Permissions".
- Rationale: User: each package should have full set of permissions.
- Date: 2026-12-04
- Raised by: user

## D-020: How should the suite's shared config sections (routes, MCP, authorization) be shaped and defaulted?
- Choice: Shared config pattern, everything on by default, local MCP only in local. `config/atrium.php` lists `routes`, `mcp`, `authorization`, `abilities`, `policies` and `audit` together, in that order, as every suite package does (Keystone's `ConfigShape` checks it). `routes.enabled` (`ATRIUM_ROUTES_ENABLED`), `mcp.web.enabled` (`ATRIUM_MCP_WEB_ENABLED`), `authorization.enabled` (`ATRIUM_AUTHORIZATION_ENABLED`) and `audit.enabled` (`ATRIUM_AUDIT_ENABLED`) default on; `mcp.local.enabled` (`ATRIUM_MCP_LOCAL_ENABLED`, handle `atrium`) defaults to `APP_ENV === 'local'`. Atrium's `mcp.enabled`/`path`/`middleware` (never released) become `mcp.web.enabled`/`route`/`middleware` (default `['api', 'auth:api', Authorize::class]`). `authorization.enabled` has the suite's shared meaning: off, the `atrium.gate` check and the manage-global ability pass for any signed-in user, while the guard still authenticates and dashboard ownership and shares still decide personal dashboards; `gate`, `abilities` and `policies` keep working. Atrium still registers its MCP server itself (it adds the OAuth routes and the `atrium.mcp` name, which Keystone's `registerMcpServer()` does not) but reads the same keys with the same defaults through `Package::flag()`.
- Rationale: User: "make all apis enabled by default across all, same for auth and mcp (local only for local dev). make sure settings follow the same pattern across all packages."
- Date: 2026-12-07
- Raised by: user
