---
name: atrium-development
description: >
  Configure and apply the headless Atrium dashboard package in Laravel
  applications: its JSON API and Passport auth, its MCP server, the
  prebuilt Nuxt front end it serves and the front-end modules packages
  register with defineAtriumModule(), the authorization gate, dashboard
  policies, sharing, global dashboards and cloning, events, plugins,
  widgets and their settings, screen extensions (tabs and sections added
  to any declared screen) and the suite integrations.
license: MIT
metadata:
  author: Jay Fletcher
---

# Atrium

Use this skill when a Laravel application needs to integrate the Atrium package, or when a package needs to expose itself inside an Atrium dashboard.

Atrium 2.1 serves a JSON API (routes named `atrium.*`, signed in through Laravel Passport), an MCP server with one tool per route, and renders the API with a Nuxt 4 front end it ships prebuilt in the package: one Blade page, `atrium::app`, at `atrium.client_path` (default `/atrium`) loads it, so the app needs no Node and no build. Everything a package shows is data from PHP plus a Vue component its front-end **module** registers under the same key. The page is the only HTML Atrium renders.

## Primary Goal

- apply the `refactor-circus/atrium` public API in the smallest correct way

## Workflow

### 1. Inspect the Laravel app context

- confirm the app is a Laravel project with `refactor-circus/atrium` installed, and which release (`^4` is Atrium on Keystone 4 and Keen 4, opting in to Keen's history route and tool; `^3` was Atrium on Keystone 3 and Keen 3; `^2.1` was the Nuxt front end on Passport auth; `^2.0` was headless on the session; `^1` and `^0.1` were Blade)
- read `config/atrium.php` if it has been published; a v1 config with `path`, `domain`, `middleware`, `alpine` or `logout_route` needs upgrading (see the package CHANGELOG's v2.0.0 upgrade guide), a v2 one still holding `'middleware' => ['web', 'auth', Authorize::class]` under `routes` needs the v2.1 stack (the v2.1.0 upgrade guide), and an app moving from 2.x to 3.0 follows the package's UPGRADE.md ("Upgrading to 3.0 from 2.x")
- Atrium requires Keystone (`refactor-circus/keystone` `^4.0`) and Keen (`refactor-circus/keen` `^4.0`) among the suite packages: every other suite package the app uses needs its release on Keystone 4 and Keen 4 before Atrium 4 installs
- check whether a role store (refactor-circus/guardian) is installed or an `atrium.view` gate (or the v2.0 `viewAtrium` gate) is already defined, whether Passport is installed (`passport:install` run, an `api` guard with the `passport` driver, `HasApiTokens` on the user model), and whether the app grants `atrium.dashboards.manage-global` (or defines the `manageAtriumGlobalDashboards` gate (its name before D-019))
- check whether the app sets `atrium.client.enabled` to `false` (it serves a front end of its own against the API), or already loads modules or scripts of its own (`Atrium::module()`, `Atrium::script()`, `atrium.scripts`)

### 2. Install and secure the API

```bash
php artisan passport:install
php artisan atrium:install
php artisan vendor:publish --tag="atrium-migrations"
php artisan vendor:publish --tag="keen-migrations"
php artisan migrate
```

Atrium requires `laravel/passport`: `passport:install` is Passport's own install, then give the `api` guard the `passport` driver (`'api' => ['driver' => 'passport', 'provider' => 'users']`) and the user model `HasApiTokens` (and `Laravel\Passport\Contracts\OAuthenticatable`). Atrium never loads its migrations: the app publishes them (`atrium-migrations`) and `php artisan migrate` runs them as its own. It also brings Keen (`refactor-circus/keen`), whose migrations are published the same way (`keen-migrations`, Keen 3.1+; Atrium requires `^3.1`). An app that already ran Atrium's migrations from the package (before 3.2), or Keen's (before Keen 3.1), must not publish them: `vendor:publish` re-dates every file and `migrate` would try to create the existing tables; copy them with their original names instead (`cp vendor/refactor-circus/atrium/database/migrations/*.php database/migrations/`, and the same from `vendor/refactor-circus/keen/database/migrations/`). There is no other host step.

The page is served at `atrium.client_path` (default `/atrium`) and the API under `atrium.routes.prefix` (default `atrium/api`). Atrium ships no login UI: the page runs on the app's session, the API on Passport's `auth:api` guard, each with `Authorize::class` last:

```php
'routes' => [
    'enabled' => true,
    'prefix' => 'atrium/api',
    'middleware' => ['api', 'auth:api', Authorize::class],
],

'client' => [
    'enabled' => true,
    'middleware' => ['web', 'auth', Authorize::class],
],
```

The page's route runs Passport's `CreateFreshApiToken` after `client.middleware`, so the front end calls the API with the `laravel_token` cookie and the page's CSRF token, and holds no token. A guest gets 401 JSON from the API and is sent to the app's login route by the page. Then grant the `atrium.view` ability. With Guardian, run `php artisan guardian:sync-permissions` (it seeds `atrium.view` into the `admin` and `member` roles; `atrium.dashboards.manage-global` goes to nobody by default). Without a role store, define it in a service provider, or implement `RefactorCircus\Atrium\Domains\Access\Contracts\AtriumUser` (`canAccessAtrium(): bool`) on the user model:

```php
Gate::define('atrium.view', fn ($user) => $user->is_admin);
```

An app that already defines the v2.0 `viewAtrium` gate keeps working. While none of these exists, any authenticated user gets in under `APP_ENV=local` and nobody elsewhere: warn the user never to run a shared dev or staging server with `APP_ENV=local` and no gate.

`atrium.routes.middleware` must stay a list of strings: Keystone 3 replaces anything else (a single string, a keyed array, a closure in the list) with `['api', 'auth:api']`, which drops `Authorize`.

### History (served by Keen)

Keen records Atrium's dashboard changes and serves Atrium's history: the route `GET {atrium.routes.prefix}/history` (`GET atrium/api/history`, in Atrium's API group behind `atrium.routes.middleware`, so keep `Authorize::class` there) and the MCP tool `list-atrium-history-tool` on Atrium's server, with Keen's filters (`subject_type` with `subject_id`, `action`, `per_page`, `cursor`). Keen 4 serves them only because Atrium opts in: `Keen::historyRoutes('atrium')` in Atrium's API group while `atrium.keen.history.routes` is on, and `Keen::historyTools('atrium')` in `AtriumServer::createContext()` while `atrium.keen.history.mcp` is on (both default `true`, `ATRIUM_KEEN_HISTORY_ROUTES` / `ATRIUM_KEEN_HISTORY_MCP`, read as booleans). Atrium gives Keen its rule with `Keen::authorizeHistory('atrium', …)` in `AtriumServiceProvider::boot()` (`AtriumHistory::allows()`):

- a guest is refused (401);
- the whole history needs the `atrium.audit.view` ability, asked like Atrium's other abilities (the role store, then the Gate; every signed-in user while `atrium.authorization.enabled` is off). Guardian seeds it into `admin` (`php artisan guardian:sync-permissions`); without a role store, `Gate::define('atrium.audit.view', fn ($user) => $user->is_admin)`;
- one dashboard's history follows that dashboard's `view` policy, and a deleted dashboard's history `viewAny` on its class.

`atrium.audit.enabled` (`ATRIUM_AUDIT_ENABLED`) off keeps Atrium's changes out of Keen's log, answers the route with 404 and unlists the tool; Keen's `keen.history.enabled` turns history off for every package. The route and tool are Keen's: `Parity::owns()` leaves them out of Atrium's API (its controller is not under `RefactorCircus\Atrium\`), and they are not in Atrium's `openapi.json`.

Another client of the API (a front end on another origin, a script) sends a Passport access token in the `Authorization` header, or the app swaps the guard: `['api', 'auth:sanctum', Authorize::class]` for Sanctum. Cookie auth across origins needs the host's CORS (`paths` including the prefix, `supports_credentials`) and CSRF setup (`/sanctum/csrf-cookie`, stateful domains, `statefulApi()`); token auth sends the `Authorization` header, set with `useAtrium().auth({ headers, credentials, onUnauthorized })`. The host owns token storage. The suite packages' APIs keep their own middleware: put the guard in each package's `routes.middleware` to serve it to the page.

### 3. The MCP server (on by default)

Atrium serves an MCP server (laravel/mcp) with one tool per `atrium.*` API route, named after it with dots as dashes (`atrium-dashboards-show`), each running the route's gate, policies, Data `rules()` and action. Its config follows the suite's shared shape (D-020): `atrium.mcp.web.enabled` is on by default (`ATRIUM_MCP_WEB_ENABLED=false` turns it off, read as a boolean); it is served at `atrium.mcp.web.route` (default `mcp/atrium`, the route `atrium.mcp`) behind `atrium.mcp.web.middleware` (default `['api', 'auth:api', Authorize::class]`), and Atrium registers laravel/mcp's OAuth routes (`Mcp::oauthRoutes()`) so clients sign in through Passport. `atrium.mcp.local.enabled` serves it over stdio as `php artisan mcp:start atrium` (`atrium.mcp.local.handle`), on only while `APP_ENV` is `local` (`ATRIUM_MCP_LOCAL_ENABLED`). `atrium.authorization.enabled` (`ATRIUM_AUTHORIZATION_ENABLED`, on by default) is a security setting: off, every signed-in user passes the `atrium.view` gate and the manage-global ability, while ownership and shares still decide personal dashboards. Errors are `isError` results with a `code` (`forbidden`, `not_found`, `validation` with field-keyed `errors`, `conflict`). Never drop the guard from its middleware. A package adding an `atrium.*` route needs a tool too: `RefactorCircus\Atrium\Testing\Parity::check()` lists the `missing` and `stray` ones (a route whose controller is outside `RefactorCircus\Atrium\`, such as Keen's history route, is not Atrium's: `Parity::owns()`). Atrium adds Keen's `list-atrium-history-tool` to the server while `atrium.keen.history.mcp` is on (see "History" above).

With refactor-circus/cortex 3 installed, Cortex offers Atrium's MCP server to its agents while `atrium.cortex.enabled` is on (the default; `ATRIUM_CORTEX_ENABLED=false` turns it off, read as a boolean). Each tool runs as the user the agent acts for, with its route's authorization, and agents can then reach the dashboard-writing tools: `atrium-dashboards-store`, `-update`, `-destroy`, `-layout` and `-clone`, and `atrium-dashboards-shares-store`, `-update` and `-destroy`. Atrium does not require Cortex. Tell the user to turn the switch off if agents should not change or share dashboards.

### 4. The front end and modules

Nothing to install or build for the front end: after the install above, opening `/atrium` is enough. The page loads Atrium's prebuilt app from the package and its files from the `/vendor/atrium/{owner}/{version}/{path}` route (`atrium.assets.path`): never `vendor:publish` assets, and delete a v1 `public/vendor/atrium`.

- `atrium.client_path` (default `/atrium`) is where the page is served and the base of every front-end path: nav and search links are sent as `link: {path, external}` relative to it, and unsafe URLs as `link: null`. Link a nav item to a front-end page with `->path('/billing/invoices')`.
- Keep a package's module and the Composer package on one release: the shell's `api_version` is compared with the SDK's version, and a mismatch shows a warning banner.
- A package's front end is a **module**: Vue code built with Atrium's Vite preset (`atriumModule()` from `@refactor-circus/atrium/vite`, the SDK `github:refactor-circus/atrium#v2.1.0&path:ui/sdk` as a dev dependency) into a committed `dist/atrium/`, declared in the package's `composer.json` with no Composer dependency on Atrium, and discovered by `php artisan atrium:discover` (run by `package:discover`):

```json
"extra": { "atrium": { "scripts": ["dist/atrium/atrium.js"], "styles": ["dist/atrium/atrium.css"] } }
```

- Its entry registers one component per key, its pages and the rest:

```ts
export default defineAtriumModule({
  key: 'billing',
  routes: [{ path: '/billing/invoices', name: 'billing-invoices', component: () => import('./pages/Invoices.vue') }],
  widgets: { 'billing.revenue': RevenueWidget },
  extensions: { 'acme.invoices': InvoicesTab },
  settingsPanels: { billing: BillingSettings },
  responseHandlers: {},
  messages: { en: { billing: { title: 'Billing' } } },
})
```

- Atrium 2.1's shared modules are `ATRIUM_SHARED_API` `2.0`: a module built against the v2.0 SDK (shared API `1.x`) is refused while the others load. Rebuild it against the v2.1 SDK; its code does not change.
- An application adds its own module or files from a provider: `Atrium::module(base_path('atrium'))`, `Atrium::script('resources/js/atrium.ts')` (an entry of its Vite build, or a URL), `Atrium::style(...)`, or `atrium.scripts` / `atrium.styles`; they load after every package's. `atrium.disabled` hides a module by key; `atrium.client.enabled = false` turns the page off for an app with its own front end.

A key with no component renders a fallback card. Widget components get `data` and `settings` props, extensions `data` and `record`, settings panels `data`. `useAtriumApi()` is an ofetch client of Atrium's API signed like every Atrium request, for a module's own pages; `useAtriumClient()` is its typed twin. `useAtrium()` still exposes the registry (`.auth()`, `.widget()`, `.extension()`, `.settingsPanel()`, `.responseHandler()`, `.notify()`) for a module's `setup()`. MODULES.md in the package is the full contract.

A module's pages compose Nuxt UI (`@refactor-circus/atrium/ui`, its types too: `import type { TableColumn } from '@refactor-circus/atrium/ui'`, never `@nuxt/ui`) and the SDK's `Atrium*` components: `<AtriumPageHeader>` (`title`/`leading`/`description`/`meta` slots, `back`), `<AtriumDetails :items="[{ key, label, value, mono, href }]">` for a record's facts, `<AtriumSelect blank="Any">` for a select with a blank item (`<USelect>` refuses `''`), `<UTable>` (the deck's look comes from Atrium's theme) and `<UEmpty>`. Never raw `<table>`, `<select>`, `<input>`, `<button>` or `<a href>`: Atrium no longer styles them (D-093). In tests, drive Nuxt UI with `@refactor-circus/atrium/testing` (`tableRow(wrapper, testid)` for the row whose first cell carries `testid`, `tableCellText()`, `chooseOption()`, `pickOption()`, `setChecked()`, `setNumber()`, `setField()`) and guard with `expect(rawHtmlIn('src')).toEqual([])`.

Icons are Iconify names (`i-lucide-home`). The front end bundles `lucide` locally and never calls the Iconify API; a module adds packs with `addAtriumIcons()`, or set `atrium.icons.remote` to `true`. Atrium's strings ship in `en`, each module brings its own `messages`, and the front end switches to the shell's `locale`.

### 5. Add a plugin

A plugin is how anything appears in the dashboard. Generate one with `php artisan atrium:plugin BillingPlugin`, then extend `RefactorCircus\Atrium\Domains\Plugins\Support\Plugin` and implement only the methods needed:

- `navigation()` returns `NavItem` objects (`RefactorCircus\Atrium\Domains\Navigation\Data\NavItem`). Link them to front-end pages with `->path('/billing/invoices')` (`->url()` is a URL the host serves), give them `->icon('i-lucide-receipt')`, and gate them with `->can($ability, $arguments)`, `->feature(...$features)`, or `->authorize(fn (Request $request) => bool)`; every rule must pass, and children are filtered the same way
- `navigationGroups()` returns `NavGroup::make($name)` rules (and `->icon()`, `->sort()`) for a whole group
- `features()` lists features that must all be on for the plugin to appear at all; its routes 404 otherwise
- `routes()` registers JSON routes inside Atrium's API group, under `plugins/{key}` and named `atrium.plugins.{key}.*`: name each by its operation only (`->name('invoices.index')`)
- `widgets()` returns `WidgetDefinition` objects (`RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition`) offered in the widget picker, with a `resolve(fn (array $settings) => [...])` for their data; `->settings(['limit' => ['required', 'integer']])` and `->defaults(['limit' => 10])` declare the placement settings (validated on every layout save, merged over the defaults, 422s keyed `widgets.{i}.settings.{key}`; defaults are merged on read, never stored); `->lazy()` sends the placement without data and the front end fetches it from `atrium.dashboards.widgets.show` by uuid; `->component('...')` renders with another registered key
- `settings()` returns a `SettingsPanel` (`RefactorCircus\Atrium\Domains\Settings\Data\SettingsPanel`) with a `resolve()` for its data
- `search()` returns a `SearchSource` (`RefactorCircus\Atrium\Domains\Search\Data\SearchSource`, results are `Data\SearchResult`, linked to front-end paths) for the ⌘K palette. Give it a `label()` and `description()`: sources run with `atrium.search.concurrency` (`sync` by default; `process` runs them concurrently, at most `atrium.search.concurrency_limit` at once when classification is off, and is the only driver that enforces timeouts), a `q` shorter than `atrium.search.min_length` (2) answers 422, a source that throws or exceeds its timeout (`atrium.search.timeout`, or `->timeout($seconds)`) is reported and skipped, results are capped by `atrium.search.results.per_source` and `.total`, and with `atrium.search.classification.enabled` and laravel/ai installed only the `atrium.search.classification.sources` most likely sources run
- `authorize(Request $request)` hides the whole plugin when it returns false

Every resolver must return JSON-serializable data (scalars, arrays, `JsonSerializable`, `Arrayable`, backed enums, dates); a closure, an `Htmlable` or another object throws `UnserializableDataException`. Prefer JSON resources. Outside `local` and `testing` a failing resolver is isolated (`data: null` plus `error`) and reported.

Atrium has no permission or feature-flag system of its own. `can()` asks Laravel's Gate unless the application calls `Atrium::resolvePermissionsUsing()`, and `feature()` is always on until the application calls `Atrium::resolveFeaturesUsing()` (for example with Pennant; refactor-circus/pennantplus v2 no longer registers a resolver). Guard other routes with the `atrium.feature:{features}` middleware.

Register it one of two ways. Packages declare the class in their `composer.json` under `extra.atrium.plugins` and Atrium discovers it (cached in `bootstrap/cache/atrium-plugins.php` by `atrium:discover`, which `package:discover` and `optimize` run; `optimize:clear` removes it). Applications call `Atrium::plugin(BillingPlugin::class)` in a service provider's `boot()` method.

### 6. Suite integrations

Atrium hosts the front ends of the suite packages Cortex, Guardian, Impex, Keen, PennantPlus, Polycart, Roster and Showroom: in v2 they ship a JSON API and MCP server plus their own Atrium module (the package's `atrium/`, built into its committed `dist/atrium/` and declared under `extra.atrium`, so installing the package loads it), which renders their pages under `/{pkg}/`. Their nav, widgets, settings panels, search sources, screens, feature flags and hooks are declared by each package's integration manifest (`dist/atrium/integration.json`, named by `extra.atrium.integration`; its source `atrium/src/integration.json`), which Atrium checks against the schema `@refactor-circus/atrium/schema/integration.schema.json`. Atrium has no PHP of any package (its only Keen call is the history rule above); do not look for an Atrium plugin in those packages.

- An integration registers when Atrium finds its manifest (an installed package's, after `php artisan atrium:discover`; an `Atrium::module(path)` folder's; or the app's own, `Atrium::integration(path or array)`) and `atrium.integrations.{pkg}.enabled` is true (boolean-coerced). Set it to `false` to hide an installed package. Labels are plain English through `__()`: translate them in the app's `lang/{locale}.json`.
- It needs an API base: `atrium.integrations.{pkg}.api_base`, or else the package's own `{pkg}.routes.prefix` while `{pkg}.routes.enabled` is on. Every suite package serves its API by default (`polycart.routes.enabled`, `roster.routes.enabled` and the rest are on), behind `auth:api` in its `routes.middleware`; keep an authentication middleware there. With a package's `routes.enabled` off and no `api_base`, the integration does not register (Atrium logs a warning naming both keys).
- It is active per user while every name in `atrium.integrations.{pkg}.features` is active: with Laravel Pennant installed through `Feature::for($user)->active()`, so `Feature::for($user)->deactivate('polycart.atrium')` hides Polycart from one user (each manifest names `{pkg}.atrium`, which Atrium defines as on until the app defines it); without Pennant every flag is on.
- Cross-package hooks are declared by the package whose API they call, with defaults in its manifest; move them with `atrium.integrations.cortex.redirect_domains.screens`, `atrium.integrations.impex.run_link.screens`, `atrium.integrations.keen.history` and `atrium.integrations.guardian.screens` (and Showroom's transfers with `atrium.integrations.showroom.transfers.flow_prefix`); each registers only while both its integrations are registered. Set a whole map (`scope_types`, `screens`), not one key of it: the manifest's default is replaced as a whole.
- In a module, integration components call their package's API through `useAtriumIntegration(pkg).client`, an `openapi-fetch` client signed like every Atrium request (or `useAtriumIntegration(pkg, createXClient)` with the package's own client); a host serving a package elsewhere sets `atrium.integrations.{pkg}.api_base`. Override an integration page from the app's own module with a route of the same name and path.
- Guardian (roles, permissions, two-factor, sessions, API tokens, the security log, IP rules, SSO and SCIM) serves its API by default too (`guardian.routes.enabled`), behind its `routes.middleware`. Roles and permissions are Guardian's screens (`/guardian/roles`, `/guardian/permissions`), not Roster's. Map scopes with `atrium.integrations.guardian.scope_types` (null reads `guardian.adopt.scope_types.{key}`), and place Guardian's tabs on Roster's screens with `atrium.integrations.guardian.screens`. Put `guardian.two-factor` and `guardian.session` on Atrium's and the packages' route groups; Guardian's module then sends a user who owes a second factor to `/guardian/two-factor/challenge` or `/setup`. Expose `Guardian-Two-Factor-Deadline` through CORS on split hosts; API tokens need `guardian.tokens.driver` (501 without one); passkeys need `web-auth/webauthn-lib`, HTTPS and a `guardian.two_factor.passkeys.rp_id` matching the page's host.
- React to every package response with a module's `responseHandlers` (`{ key: (response, request) => ... }`) or `useAtrium().responseHandler(key, ...)` in its `setup()`; Guardian's two-factor redirect is one.
- Integration nav items are not hidden by package permissions; the package's 403 shows a no-access state. Operator modes (`show_all`) are gone, and v1 actions without a v2 route are listed in the CHANGELOG.

### 7. Themes

The shell sends every theme with its design tokens, and the front end applies the chosen one on `:root`: the built-in `atrium`, `harbor`, `sunset`, `forest`, `midnight` and `ledger`, any under `config('atrium.themes.available')` (token => value, light and `-dark` together), and any a package registers with `Atrium::theme(Theme::make('key')->label(...)->icon('i-lucide-...')->colors([...]))`. `atrium.themes.default` picks the default; the switcher shows while the `atrium.themes.switcher_feature` feature is on (Atrium's `ThemeSwitcherFeature`; always with no feature resolver or when null). `config('atrium.theme')` retunes the built-in `atrium` theme. No Tailwind build is required in the Laravel app. Nuxt UI's defaults are compiled into Atrium's build; retune the look with theme tokens and an app stylesheet (`Atrium::style()`), not an `app.config.ts`.

### 8. Sharing, global dashboards and who may change them

Dashboards are named by `uuid` in every route, input and payload. A dashboard reaches a user as `owner` (theirs), `edit` (an `edit` share) or `view` (a `view` share, or a global dashboard), sent as `permission` with `owned` and `is_global`; one they may not view answers 404.

- **Shares.** The owner shares with an audience through `atrium.dashboards.shares.store` (`{audience_type, audience_id, permission, label}`; `label` is required and typed by the owner; storing an existing audience again replaces its share), and edits or removes one by its uuid (`.update`, `.destroy`). Only the owner may list, add, change or remove shares. `edit` lets the audience rename and lay the dashboard out, never delete or share it.
- **Audiences.** `atrium.audiences.types` maps aliases to models (default `['user' => null]`, the auth provider's model); `atrium.audiences.resolver` names a `RefactorCircus\Atrium\Contracts\ResolvesAudiences` returning `[alias => list<key>]` for a user (default `UserAudienceResolver`, the user alone). Team or role shares need the app's own resolver, which must return only audiences the user truly belongs to. Deleting an audience model deletes its shares.
- **Global dashboards.** `is_global: true` has no owner, is seen by everyone and cannot be shared. Creating, changing, laying out, deleting or toggling one needs the ability named by `atrium.abilities.manage_global_dashboards` (default `atrium.dashboards.manage-global`); granted nowhere, it denies, so grant it to a Guardian role or define it: `Gate::define('atrium.dashboards.manage-global', fn ($user) => $user->is_admin)`. the `manageAtriumGlobalDashboards` gate (its name before D-019) still grants it while defined.
- **Clone.** `atrium.dashboards.clone` (`POST dashboards/{dashboard:uuid}/clone`, optional `name`) copies any dashboard the user may view into one of their own, placements and settings included, shares not.
- **Default.** `atrium.dashboards.default` opens the user's own default, else the first global dashboard, else the first they may view; 404 with none.

The gate decides who reaches Atrium at all. Each dashboard request is then checked against the policy in `config('atrium.policies')`: `create` on `DashboardModel::class` to store, `update`/`delete` on the dashboard to rename or remove it, `share` to manage its shares, `clone` to copy it, and for a layout save `update` on the dashboard, `delete` on each placement it removes, and `create` on `DashboardWidgetModel::class` (all in `RefactorCircus\Atrium\Domains\Dashboard\Models`). Responses carry `meta.abilities` (`update`, `delete`, `share`, `clone`) so the front end hides what would fail. `DashboardWidgetPolicy` and `DashboardSharePolicy` defer to the dashboard. To change the rules, extend `RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardPolicy` and point `atrium.policies` at it:

```php
'policies' => [
    DashboardModel::class => App\Policies\AtriumDashboardPolicy::class,
    DashboardWidgetModel::class => DashboardWidgetPolicy::class,
    DashboardShareModel::class => DashboardSharePolicy::class,
],
```

### 9. React to dashboard changes

- Model events: `RefactorCircus\Atrium\Domains\Dashboard\Events\{Entity}{Hook}Event` (e.g. `DashboardCreatedEvent`, `DashboardWidgetDeletedEvent`, `DashboardShareDeletedEvent`), synchronous, with `$event->dashboard` / `$event->widget` / `$event->share`, `model()` and `hook()`.
- Actions take Data objects, never arrays: `app(CreateDashboardAction::class)->execute(new CreateDashboardData('Operations'), $user)`; also `UpdateDashboardData` (partial, fields left out stay) and `SaveDashboardLayoutData` (`new SaveDashboardLayoutData([new WidgetPlacementData('billing.revenue', gridWidth: 6)])`), in `RefactorCircus\Atrium\Domains\Dashboard\Data`. A layout is the full layout: placements are matched by `uuid`, one without a uuid is new, and one left out is deleted (orphans are kept). `version` guards against stale saves (409); code that vouches for the state may leave it out. Use `XData::from($input)` to validate untrusted input.
- Action events: `RefactorCircus\Atrium\Domains\Dashboard\Events\*ActionEvent` pairs per action (sharing, share updates, unsharing and cloning included), a start event carrying the input Data (`DashboardLayoutSavingActionEvent`, `DashboardSharingActionEvent`) and a finish event carrying the result (`DashboardLayoutSavedActionEvent`, `DashboardClonedActionEvent`), which fires only after commit.
- Listen to a whole family through `RefactorCircus\Keystone\Contracts\ModelLifecycleEvent`, `ActionStartingEvent` or `ActionFinishedEvent`.

```php
Event::listen(DashboardCreatedActionEvent::class, fn ($event) => Log::info('Dashboard created', ['uuid' => $event->dashboard->uuid]));
```

In tests, fake only the events being asserted: `Event::fake([DashboardCreatedActionEvent::class])`.

## Screen extensions

Any package can add tabs and sections to any screen that declares itself, without the screen knowing the package exists. A screen declares only its key (`{package}.{screen}`), record, kind, built-in tabs and slots. Atrium's own declared screens are `atrium.settings` (a list screen, one row per settings panel) and `atrium.settings-panel`. Each extension is sent as `{key, label, component, data}` and rendered by the Vue component a module registered under its `component`, in the `extensions` of `defineAtriumModule()`.

### Register from boot() only

Register through `Atrium::screens()` (`RefactorCircus\Atrium\Domains\Screens\Services\ScreenExtensions`) from a service provider's `boot()`, never during a request: the registry lasts for the process and nothing can be unregistered. Registration keeps a copy of the definition.

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Data\SectionDefinition;
use RefactorCircus\Atrium\Domains\Screens\Data\TabDefinition;
use RefactorCircus\Atrium\Facades\Atrium;

Atrium::screens()
    // A tab on one screen, opened with ?tab=acme.invoices.
    ->tab('crm.customer', TabDefinition::make('acme.invoices')
        ->label('Invoices')
        ->icon('i-lucide-banknote')
        ->permission('acme.invoices.view')
        ->resolve(fn (?Model $record, Screen $screen): array => ['invoices' => InvoiceResource::collection(Invoice::forCustomer($record)->get())]))
    // A section in one slot of one screen, rendered by another component key.
    ->section('crm.customer', 'aside', SectionDefinition::make('acme.balance')
        ->component('acme.balance-card')
        ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $request->user()?->can('view', $record) === true))
    // A row section: once per row of a list screen, the row as $record.
    ->section('crm.customers', 'row.actions', SectionDefinition::make('acme.row-balance')
        ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $record instanceof Customer))
    // A wildcard section on every screen declaring the slot: return early.
    ->section('*', 'aside', SectionDefinition::make('acme.notes')
        ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $screen->kind === Screen::DETAIL
            && $record !== null
            && $request->user()?->can('acme.notes', $record) === true));
```

In the package's module: `defineAtriumModule({ key: 'acme', extensions: { 'acme.invoices': InvoicesTab, 'acme.balance-card': BalanceCard } })`, one component per key.

- Targets: an exact key (`crm.customer`), `{package}.*` (every screen of one package) or `*` (every screen). A registration for a screen nobody declares is never sent, with no error; a section on an undeclared slot never runs its closures.
- Keys: always `vendor.key` (`acme.invoices`), matching `^[a-z0-9][a-z0-9._-]*$`. A registered tab may not reuse a built-in tab key (`overview` included); it is skipped and reported.
- Rendering: `component()` defaults to the extension key; the Vue component gets the resolver's data as `data` and the screen's record as `record`.
- Visibility is default-deny: `permission()` (asked through the screen's `access` closure; a screen without one hides it), `authorize()`, both when both are set, or `public()`. A throwing `authorize()` is a denial, reported once per request.

### Closures and evaluation order

Every closure takes the `Screen` last: `authorize(fn (Request $request, ?Model $record, Screen $screen): bool)` and `resolve(fn (?Model $record, Screen $screen): array)`. `$record` is the screen's record, or the row inside a row slot. The host authorizes first and resolves the screen only then; tab visibility is checked at resolve, section visibility for each slot sent (per row in a row slot); resolvers run only for the open registered tab and each sent section; answers and data are memoized per request. Wildcard and row-slot closures run on every matching screen or row, so keep them cheap: return early on `$screen->key` or `$screen->kind`.

### Tabs, panels and failures

- `?tab={key}` opens a tab. An absent or unknown key opens the default tab (200); a registered tab the viewer cannot see answers 403. That 403-versus-200 difference reveals which keys exist, which is accepted, so never put secrets in a key. Only the open tab's data is resolved.
- The tab bar shows with two or more visible tabs. A screen without built-in tabs gets `overview`; registered tabs follow the built-ins and are never the default. Atrium translates no labels.
- `$screen->reserve('salaries')` reserves keys of built-in tabs this viewer may not open: a registered tab with one is skipped and reported, as for a built-in key; reserved keys are never sent, and `?tab=` naming one opens the default (200).
- An open registered tab's panel replaces the host's page content: `header.actions` is always sent, `before`, `after`, `aside` and row slots only on a built-in tab.
- A failing tab or section is sent with `data: null` and an `error` outside `local` and `testing` (reported, the screen still answers 200), and the front end shows an error card; in `local` and `testing` it throws (500).
- A section renders inside the host's page but writes through the registrant's own routes and authorization.

### Duplicates

- Same key twice on one target string (and slot): throws `InvalidArgumentException` in `local` and `testing`; in production and any other environment it is reported once through `report()`, the later one is skipped and the first kept.
- Same key on one screen through different targets: the more specific wins (exact, then `{package}.*`, then `*`); the rest are skipped and reported once per request.

### Declaring a screen (host side)

```php
$screen = Screen::standard('acme.invoice', Screen::DETAIL) // header.actions, before, after, aside
    ->record($invoice)
    ->tabs([['key' => 'details', 'label' => __('Details'), 'icon' => 'i-lucide-file-text']])
    ->access(fn (string $permission, Request $request, ?Model $record): bool => Gate::forUser($request->user())
        ->allows($permission, $record ? [$record] : []));

$resolved = app(ScreenExtensions::class)->resolve($screen, $request); // after the host's own authorization

return InvoiceResource::make($invoice)
    ->additional(['screen' => ResolvedScreenResource::make($resolved)->resolve($request)])
    ->response();
```

`Screen::standard($key, Screen::LIST)` gives `header.actions`, `before`, `after` and the row slot `row.actions`; add more with `slots()` / `rowSlots()`, and pass a list screen's rows with `ResolvedScreenResource::make($resolved)->withRows($rows)`. `ResolvedScreenResource` is `RefactorCircus\Atrium\Domains\Screens\Http\Resources\ResolvedScreenResource`. In the package's Vue page, render the payload with `<AtriumScreen :screen="screen" :record="invoice">`, putting the built-in tab's content in its default slot.

### Suite rule and config defaults

Atrium requires Keystone (`refactor-circus/keystone`) and Keen (`refactor-circus/keen`) among the suite packages; every other suite package is a `suggest`, and a package's Atrium UI loads only when Atrium is installed. A package never names another package's screens in code: it ships editable defaults in its own config, applied only when the target screen exists, which the application may change or empty.

```php
// config/acme.php
'atrium' => ['screens' => ['crm.customer' => 'tab', 'crm.contact' => 'aside']],

// AcmeServiceProvider::boot()
if (class_exists(Atrium::class)) {
    foreach (config('acme.atrium.screens', []) as $target => $slot) {
        $slot === 'tab'
            ? Atrium::screens()->tab($target, $this->invoicesTab())
            : Atrium::screens()->section($target, $slot, $this->balanceSection());
    }
}
```

In tests, use `RefactorCircus\Atrium\Testing\ResetsScreenExtensions` on the test case: it snapshots the registry after boot and restores it after each test.

## Rules, References, and Templates

Read before executing:

- `config/atrium.php` for `routes` (`enabled`, `prefix`, `middleware`), `client_path`, `client` (`enabled`, `middleware`), `assets.path`, `scripts`, `styles`, `icons.remote`, `mcp` (`enabled`, `path`, `middleware`), `gate`, `policies`, `abilities.manage_global_dashboards`, `audiences` (`types`, `resolver`), `tables` (table names, set before migrating), `audit` (`enabled`: Keen records Atrium's changes and serves its history), `cortex` (`enabled`: Cortex 3 offers Atrium's MCP server to its agents), `discover`, `plugins`, `disabled`, `search`, `themes`, `theme` and `integrations`
- the package README for the API, the auth setups, the MCP server, sharing and the front end, and MODULES.md for the module contract
- the package's UPGRADE.md when moving an app from 2.x to 3.0 (Keystone 3 and Keen 3, `atrium.audit.view`, the Cortex switch), the CHANGELOG's v2.1.0 upgrade guide when moving off v2.0 (its migration deletes every shared and ownerless dashboard: back up first), and the v2.0.0 guide when moving off v1

## Key Behaviors

- **Widgets are offered, not placed.** Returning a `WidgetDefinition` makes a widget available in the picker. Only a user adding it puts it on a dashboard. Never tell a user a widget will appear automatically.
- **Users keep multiple dashboards.** Each belongs to one user, who may share it with audiences (`view` or `edit`); a global dashboard belongs to no one and everyone sees it. Only the owner may delete, share or unshare one (the manage-global ability for a global one), unless the application swaps in its own `DashboardPolicy`. Reading never creates a dashboard; the front end creates the first.
- **Uninstalled plugins degrade gracefully.** A placement whose definition is gone is sent with `component: null` and kept by layout saves.
- **Host applications stay in control.** They choose the auth, `plugins` adds, `disabled` hides by key, and `discover: false` turns discovery off.

## Examples

- Add a "Billing" section to an existing dashboard: create a plugin with `navigation()` (front-end paths with `->path()`) and `routes()` (JSON), register it in a provider, and add the pages to the package's or the app's module (`routes` in `defineAtriumModule()`).
- Offer a revenue widget: return a `WidgetDefinition` from `widgets()` with a `resolve()` callback, register a Vue component for its key in the module's `widgets`, then tell the user to add it from the widget picker.
- Serve the API to a front end on another origin with Sanctum cookies: `['api', 'auth:sanctum', Authorize::class]` in `atrium.routes.middleware`, CORS and CSRF set up on the host, and `useAtrium().auth({ credentials: 'include' })` in that front end.

## Anti-patterns

- do not document package internals here; keep the skill focused on adoption in Laravel apps
- do not render HTML or Blade from a resolver or a plugin route; return JSON and register a Vue component
- do not place widgets on a user's dashboard programmatically as a convenience
- do not register plugin routes outside the plugin's `routes()` method, which would skip Atrium's middleware and prefix
- do not put the guard after `Authorize::class`, and do not rely on the `local` fallback instead of defining the gate
- do not keep v2's `['web', 'auth', Authorize::class]` in `atrium.routes.middleware` on v2.1: the front end calls the API with Passport's cookie, so the API needs `['api', 'auth:api', Authorize::class]` (or another token guard)
- do not turn the MCP server on without a guard in `atrium.mcp.web.middleware`, turn `atrium.authorization.enabled` off in production, or grant `atrium.dashboards.manage-global` to everyone: a global dashboard is what every user sees
- do not address dashboards by slug or id; routes, inputs and payloads use `uuid`
- do not copy the workbench's sign-in route (`/_workbench`) or its suite stand-in into an application, or store tokens on Atrium's behalf
- do not publish Atrium's assets or build its front end in the app; it ships prebuilt and serves its own files
- do not pass inline SVG or `prefix:name` icons; use Iconify names such as `i-lucide-home`
- do not bypass the policies by writing dashboards directly in a controller; call the actions, and check `$user->can(...)` first
- do not register screen extensions outside a provider's `boot()`, give them keys without a vendor prefix, or hard-code another package's screen keys in a package's code; read them from the package's own config
- do not require another suite package to integrate with it; suggest it and integrate through screens and config
- do not use the pre-release `Atrium\Atrium` namespace or the pre-domain class names (`RefactorCircus\Atrium\Plugins\Plugin`, `RefactorCircus\Atrium\Navigation\NavItem`, `RefactorCircus\Atrium\Models\Dashboard` and so on); every class lives in a domain module under `RefactorCircus\Atrium\Domains\{Access,Dashboard,Frontend,Integrations,Mcp,Navigation,Plugins,Screens,Search,Settings,Themes,Widgets}`
