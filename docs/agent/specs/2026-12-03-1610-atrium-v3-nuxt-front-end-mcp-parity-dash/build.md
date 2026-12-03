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
