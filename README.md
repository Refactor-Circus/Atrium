<p align="center">
    <img src="art/icon.png" width="160" alt="Atrium icon">
</p>

# Atrium

[![Tests](https://github.com/refactor-circus/atrium/actions/workflows/tests.yml/badge.svg)](https://github.com/refactor-circus/atrium/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/refactor-circus/atrium.svg)](https://packagist.org/packages/refactor-circus/atrium)
[![License](https://img.shields.io/packagist/l/refactor-circus/atrium.svg)](LICENSE.md)

A plug-and-play dashboard for Laravel that other packages can extend.

Atrium serves the dashboard as a JSON API (the shell: navigation, themes, settings panels, search; the user's dashboards, their widgets and who they are shared with; the screens packages extend) and renders it with a Nuxt front end it ships **prebuilt**: one Blade page at `/atrium` loads it, so your application needs no Node and no build step, as with Horizon or Telescope. Packages register a plugin on the PHP side and ship a front-end **module** (their pages, widgets, tabs, settings panels and search, built against Atrium's SDK) that the page loads beside Atrium's own. Every API route also has an MCP tool, for AI clients. Users sign in through Laravel Passport.

Upgrading? Atrium 3.2 no longer loads its migrations and requires Keen 3.1, which no longer loads its own: a host that already ran either package's migrations copies them in with their original names rather than publishing them (see [UPGRADE.md](UPGRADE.md)). Atrium 3.0 moves to Keystone 3 and Keen 3, guards the history Keen serves with `atrium.audit.view` and adds the Cortex switch: see [UPGRADE.md](UPGRADE.md) for moving from 2.x. Atrium 2.1 rebuilt the front end on Nuxt, moved the API to Passport and replaced `shared` dashboards with audience shares: see the v2.1.0 upgrade guide in [CHANGELOG.md](CHANGELOG.md), which also holds the v2.0.0 guide for moving off the Blade dashboard of v1.

## Installation

```bash
composer require refactor-circus/atrium
php artisan passport:install
php artisan atrium:install
php artisan vendor:publish --tag="atrium-migrations"
php artisan vendor:publish --tag="keen-migrations"
php artisan migrate
```

`passport:install` is Laravel Passport's own install (Atrium requires `laravel/passport`): it makes the encryption keys and the OAuth tables. Give your `api` guard the `passport` driver and your user model Passport's `HasApiTokens` (see [Authentication](#authentication)). Atrium does not load its migrations: publish them into your `database/migrations` with the `atrium-migrations` tag, then `migrate` runs them as your own. Atrium also brings [Keen](https://github.com/Refactor-Circus/Keen) (`refactor-circus/keen`), which records Atrium's dashboard changes and serves its history; publish its migrations the same way (`keen-migrations`, Keen 3.1+). There is no other host step: no Node and no front-end build.

Open `/atrium` (`atrium.client_path`). `atrium:install` publishes `config/atrium.php`. The page sits behind your `web` session and `auth` guard; its API is served under `atrium/api` (`atrium.routes.prefix`) behind Passport's `auth:api` guard, with every route named `atrium.*`. Nothing to publish, build or serve besides: the page loads its files from the package (see [The front end](#the-front-end)).

Atrium refuses everyone outside the `local` environment until you say who may open it: grant the `atrium.view` ability (see [Permissions](#permissions)). With a role store such as Guardian, `php artisan guardian:sync-permissions` seeds it into the `admin` and `member` roles. Without one, define it in a service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('atrium.view', fn ($user) => $user->is_admin);
```

The v2.0 `viewAtrium` gate still lets a user in while you define it. Or let your user model decide by implementing `RefactorCircus\Atrium\Domains\Access\Contracts\AtriumUser` (`canAccessAtrium(): bool`), which Atrium asks while no gate defines access and no role store is installed (D-086).

## Authentication

Atrium ships no login UI: your application signs the user in, and Atrium's `Authorize` middleware then checks the `atrium.view` ability (or the v2.0 `viewAtrium` gate) against that user. The page runs on your session; the API and the [MCP server](#mcp-server) run on [Laravel Passport](https://laravel.com/docs/passport)'s `auth:api` guard (D-008):

```php
// config/atrium.php (the defaults)
'routes' => [
    'prefix' => 'atrium/api',
    'middleware' => ['api', 'auth:api', Authorize::class],
],

'client' => [
    'middleware' => ['web', 'auth', Authorize::class],
],
```

The `api` group gives the routes their model binding (`{dashboard:uuid}`), `auth:api` signs the user in, and `Authorize` runs last (D-015). Set Passport up once, as its own docs say:

```bash
php artisan passport:install
```

```php
// config/auth.php
'guards' => [
    'api' => ['driver' => 'passport', 'provider' => 'users'],
],

// app/Models/User.php
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
}
```

The page's route runs Passport's `CreateFreshApiToken` after `atrium.client.middleware`, so a user the gate admits gets Passport's `laravel_token` cookie with the page. The front end then calls the API with that cookie and the page's `X-CSRF-TOKEN`, so it holds no token of its own and there is nothing to configure. A guest opening the page is sent to your login route by `auth`; a signed-in user the gate refuses gets 403 and no cookie. Keep `Authorize::class` last in both stacks: it must run after the guard.

Every API route answers JSON whatever the `Accept` header: a guest gets `401 {"message":"Unauthenticated."}`, never a redirect. When the API answers 401 (the session or its cookie expired), the front end reloads the page, and your `auth` middleware sends the user to sign in.

The suite packages' APIs keep their own middleware: to serve one to the page, put your guard in that package's `routes.middleware` (for example `roster.routes.middleware`).

### Another client of the API (Passport or Sanctum tokens)

A script or a front end on another origin sends a Passport access token in the `Authorization` header (`Bearer …`), which `auth:api` already accepts. To use another guard, swap it in (`auth:sanctum` for Sanctum):

```php
'routes' => ['middleware' => ['api', 'auth:sanctum', Authorize::class]],
```

Across origins this needs the host's own setup: add the prefix to CORS `paths` (`config/cors.php`, `'atrium/api/*'`); for cookie auth set `supports_credentials`, list the client's domain in Sanctum's stateful domains and fetch `/sanctum/csrf-cookie` first; for token auth send the `Authorization` header. A module (or the app's own script) can replace how Atrium's front end signs requests with an auth adapter:

```ts
useAtrium().auth({
  headers: () => ({ Authorization: `Bearer ${yourTokenStore.token}` }),
  credentials: 'include',
  onUnauthorized: () => yourTokenStore.refresh(),
})
```

How a token is obtained, stored and refreshed is up to you: Atrium never reads or writes it.

### The `local` gate fallback

While neither the `atrium.view` gate nor the v2.0 `viewAtrium` gate is defined, no role store is installed and the user model does not implement `AtriumUser`, `Authorize` lets **any authenticated user** through when the application runs in the `local` environment, and nobody anywhere else (with one log notice saying how to let them in). Never run a shared dev or staging server with `APP_ENV=local` unless everyone who can sign in there may see the dashboard: grant `atrium.view` instead. Once a role store is installed it has the final word, in `local` too.

## The front end

Atrium's front end is a Nuxt 4 app (`ssr: false`, client-only, no Nitro server) with Nuxt UI 4 and Pinia as Nuxt modules, Vue Router, vue-i18n and VueUse, built with `pnpm -C ui build` and committed to the package's `dist/`. It provides the shell (the section rail, ⌘K, theme switching), the dashboard page with its grid editor and dashboard switcher (with sharing and clone), the settings pages, and screens with their tabs and sections. Its sources live in `ui/` (D-079); the Nuxt app is `ui/app`.

### Serving

One Blade view, `atrium::app`, answers every path under `atrium.client_path` (default `/atrium`); the front end routes from there (`/atrium/roster/users/5`). It writes, in order: the colour-mode script and the `window.Atrium` queue; Nuxt's runtime config, `window.__NUXT__`, whose `app.baseURL` is `client_path` and whose `buildAssetsDir` and `cdnURL` point at the asset route, so one committed build serves any `client_path`; the import map of the shared modules, then Atrium's and every module's stylesheets; the boot data (the API's URL, `client_path`, the signed-in user, the locale, the CSRF token, the active integrations and the modules loaded); the mount point `#__nuxt` (`<div id="__nuxt">`, which replaced v2's `#atrium`) and one `<script type="module">` per module; and Nuxt's entry, last. A CSP nonce set with `Vite::useCspNonce()` goes on every script.

Boot order is fixed: every module's script declares the module before Nuxt's entry runs; a client plugin then installs the modules (skipping one whose integration is inactive, and reporting one that throws with `console.error` while the rest still load), adds the integration guard, and only then does the router make its first navigation and the app mount.

The files come straight from the packages through one route, `/vendor/atrium/{owner}/{version}/{path}` (`atrium.assets.path`), each URL carrying its build's hash and cached for a year: no `vendor:publish`, nothing in `public/`, nothing stale after `composer update`, the same on Octane and Vapor (D-081). Put a CDN in front of the route if you like. Only front-end files (scripts, stylesheets, fonts, images) inside a build's folder are ever served.

Set `atrium.client.enabled` to `false` to serve neither the page nor its files (a host with a front end of its own, which then talks to the JSON API).

### `client_path`

`atrium.client_path` (default `/atrium`) is where the page is served and the base of every path the front end routes to. Navigation items and search results are sent as `link: {path, external}`: a URL on your application's host (`app.url`) under `client_path` becomes a path inside the front end, and any other http(s) URL is external (opened in a new tab with `rel="noopener noreferrer"`). A link that is neither an http(s) URL nor a relative path is sent as `link: null`.

A nav item that links to a page of the front end declares it with `path()` (`NavItem::make('Invoices')->path('/billing/invoices')`): the path is sent as `{path: '/billing/invoices', external: false}` whatever `client_path` is. `url()` is a URL the host serves: a relative `url('/billing/invoices')` with `client_path` `/atrium` is outside the front end and sent as external. The suite integrations' nav items all use `path()`.

Keep the package's front end and its API on one release: they ship together. The shell sends `api_version` (`Atrium::API_VERSION`, the release's major.minor), and the front end shows a dismissible warning when its SDK's version differs.

### Modules

Everything a package shows is a Vue component its **module** registers under the key its PHP side declares: the widget, screen extension or settings panel key, unless the PHP definition names another with `->component('...')`. A module is the package's own front end, built with Atrium's preset into `dist/atrium/atrium.js` and `atrium.css`, committed, and declared in the package's `composer.json`, with no Composer dependency on Atrium (D-082):

```json
"extra": {
    "atrium": {
        "scripts": ["dist/atrium/atrium.js"],
        "styles": ["dist/atrium/atrium.css"]
    }
}
```

Atrium discovers it like a plugin (cached by `php artisan atrium:discover`, which `package:discover` runs), serves its files, and loads it on the page while its integration is active for the user (a suite integration's module) and its key is not in `atrium.disabled`. The module's entry declares what it registers:

```ts
import { defineAtriumModule } from '@refactor-circus/atrium'
import RevenueWidget from './components/RevenueWidget.vue'
import InvoicesTab from './components/InvoicesTab.vue'
import BillingSettings from './components/BillingSettings.vue'

export default defineAtriumModule({
  key: 'billing',
  routes: [{ path: '/billing/invoices', name: 'billing-invoices', component: () => import('./pages/Invoices.vue') }],
  widgets: { 'billing.revenue': RevenueWidget },
  extensions: { 'acme.invoices': InvoicesTab },
  settingsPanels: { billing: BillingSettings },
  searchSources: { billing: q => searchInvoices(q) },
  liveResolvers: { 'billing.overdue': async () => ({ badge: await overdueCount() }) },
  messages: { en: { billing: { title: 'Billing' } } },
  setup({ app, router, atrium }) {},
})
```

A widget component receives `data` (what its PHP resolver returned) and `settings` props; an extension receives `data` and `record`; a settings panel receives `data`. A key with no component registered renders a fallback card naming the key, never an error.

[MODULES.md](MODULES.md) is the full contract: the entry, `extra.atrium`, the shared modules, the preset, typed clients, tests, and how to write a module, with the eight suite packages' modules as examples.

### Your application's own scripts

An application adds its own module or scripts to the page from a service provider, loaded after every package's:

```php
use RefactorCircus\Atrium\Facades\Atrium;

Atrium::module(base_path('atrium'));          // a folder with a composer.json declaring extra.atrium
Atrium::script('resources/js/atrium.ts');     // an entry of the app's own Vite build (Vite::asset())
Atrium::script('https://cdn.example.com/x.js');
Atrium::style('resources/css/dashboard.css');
```

or with `atrium.scripts` and `atrium.styles` in the config. Such a script calls `defineAtriumModule()` like any module (or `window.Atrium.register({ … })` from a classic script).

### The shared modules and the SDK

The page's import map gives every module Atrium's own copy of `vue`, `vue-router`, `pinia`, `vue-i18n`, `@vueuse/core`, `openapi-fetch`, `@refactor-circus/atrium` (the SDK: the registry, the `useAtrium*` composables, the `Atrium*` components, the module contract and the types) and `@refactor-circus/atrium/ui` (Nuxt UI's components and composables, styled by Atrium's theme). Each specifier maps to an entry of the Nuxt build with its exports kept, so a module shares the app's own `vue`, router and Pinia store. The list is a versioned API (`ATRIUM_SHARED_API`, `2.0` since Atrium 2.1): removing a specifier or a library's new major is a new major, and a module built for another major is not loaded. A module built for `1.x` (against the v2.0 SDK) is refused, and the others still load: rebuild it against the v2.1 SDK, with no change to its code (D-009).

The SDK is `ui/sdk` in this repository. A module installs it as a development dependency from the release it targets, and builds with its Vite preset:

```json
"devDependencies": { "@refactor-circus/atrium": "github:refactor-circus/atrium#v2.1.0&path:ui/sdk" }
```

```ts
// vite.config.ts
import { atriumModule } from '@refactor-circus/atrium/vite'

export default atriumModule({ key: 'billing' })
```

`useAtriumApi()` is an ofetch client of Atrium's API signed like every Atrium client, for a module's own pages (`useAtriumClient()` is its typed twin):

```ts
const { data } = await useAtriumApi()<{ data: Invoice[] }>('/plugins/billing/invoices')
```

### Icons

Icons are [Iconify](https://iconify.design) names such as `i-lucide-home`, on the PHP side (`->icon('i-lucide-home')`, checked when the definition is built) and in components. The front end bundles every `lucide` icon and never calls the remote Iconify API, so it works offline and under a strict CSP. An unknown icon renders a fallback, not an error. A module adds another pack with `addAtriumIcons()` (`import heroicons from '@iconify-json/heroicons/icons.json'`), or set `atrium.icons.remote` to `true` to let unknown icons load from the Iconify API.

### Locales

Atrium's own strings ship in `en`; each module brings its own (`messages`). The shell sends the application's `locale` (`app()->getLocale()`), and the front end switches to it when it has messages for it; a module adds a locale with `messages: { fr: … }`. Server-side labels (navigation, widgets, panels, tabs) stay translated by Laravel.

## Writing a plugin

Generate a plugin class:

```bash
php artisan atrium:plugin BillingPlugin
```

Every method is optional. A plugin that only adds one navigation link implements one method.

```php
use Illuminate\Support\Facades\Route;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;
use RefactorCircus\Atrium\Domains\Plugins\Support\Plugin;
use RefactorCircus\Atrium\Domains\Widgets\Data\WidgetDefinition;

class BillingPlugin extends Plugin
{
    public function navigation(): array
    {
        return [
            NavItem::make('Invoices')
                ->path('/billing/invoices')       // a page of the front end
                ->icon('i-lucide-receipt')
                ->group('Billing')
                ->badge(fn () => Invoice::unpaid()->count()),
        ];
    }

    public function routes(): void
    {
        // JSON routes inside Atrium's API group, under plugins/billing and
        // named atrium.plugins.billing.*, behind its middleware.
        Route::get('invoices', InvoiceController::class)->name('invoices.index');
    }

    public function widgets(): array
    {
        return [
            WidgetDefinition::make('billing.revenue')
                ->label('Revenue')
                ->description('Revenue for the current month.')
                ->icon('i-lucide-banknote')
                ->defaultSize(4, 2)
                ->resolve(fn (array $settings) => ['total' => Invoice::revenue()]),
        ];
    }
}
```

On the front end, your package's module (see [Modules](#modules)) registers a component for `billing.revenue` under `widgets` and adds the `/billing/invoices` page to `routes`; an application does the same in its own module. A navigation link to a page nobody provides shows the front end's "page not found" panel.

### Shared plugin helpers

- `$this->featuresFromConfig('billing.atrium.features')` in `features()` returns the features listed under a config key that can be loaded, skipping feature classes whose package (such as refactor-circus/pennantplus) is missing.
- `RefactorCircus\Atrium\Support\ScreenAccess::allows('billing', 'refund', $invoice)` asks a package's policies exactly as its JSON API and MCP tools do, honouring its `authorization` switch. Use it to send which controls a user may use.

### Registering the plugin

Packages declare their plugin in `composer.json` and Atrium discovers it on install:

```json
{
    "extra": {
        "atrium": {
            "plugins": ["Acme\\Billing\\BillingPlugin"]
        }
    }
}
```

Applications register their own plugins in a service provider's `boot()` method:

```php
Atrium::plugin(BillingPlugin::class);
```

Host applications stay in control. Add plugin classes to `plugins` in `config/atrium.php`, list keys under `disabled` to hide a discovered plugin, or set `discover` to `false` to turn discovery off entirely.

Discovered plugins are cached in `bootstrap/cache/atrium-plugins.php`, as Laravel caches its package manifest, so a request does not read Composer's `installed.json`. `package:discover` (which Composer runs after every install and update) and `optimize` rebuild it, `atrium:discover` rebuilds it by hand, and `optimize:clear` (or `atrium:clear-discovered`) removes it. Without the file, plugins are read from the installed packages on every boot.

## Data sent to the client

Every resolver's output (widgets, tabs, sections and settings panels) is checked by `RefactorCircus\Atrium\Support\JsonData` before it is sent. Scalars, arrays, `JsonSerializable`, `Arrayable` (models and collections, through `toArray()`, so `$hidden` applies), backed enums and dates are accepted. A closure, an `Htmlable` or any other object throws `UnserializableDataException`, as do cyclic structures and nesting beyond the depth limit. Prefer returning JSON resources, so you choose exactly which fields leave the server.

When a resolver throws or returns something unserializable outside the `local` and `testing` environments, only that widget, tab, section or panel fails: it is sent with `data: null` and `error: {message}`, the exception is reported, and the front end renders an error card in its place. In `local` and `testing` the exception propagates (500), so you see it.

## Screen extensions

Any package can add tabs and sections to any screen that declares itself, without the screen knowing the package exists. A screen declares only generic facts: its key (`{package}.{screen}`), its record, its kind, its built-in tabs and its slots. Atrium declares its own settings pages: `atrium.settings` (a list screen whose rows are the settings panels) and `atrium.settings-panel`.

Extensions are rendered on the client: each tab or section is sent as `{key, label, component, data}`, and the front end renders the Vue component a module registered under its `component`, in the `extensions` map of `defineAtriumModule()`.

### Registering tabs and sections

Register from a service provider's `boot()`, and only there. The registry lasts for the process and nothing can be unregistered, so a registration made during a request would leak into the next one. Each registration is copied, so changing your definition afterwards changes nothing.

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Data\SectionDefinition;
use RefactorCircus\Atrium\Domains\Screens\Data\TabDefinition;
use RefactorCircus\Atrium\Facades\Atrium;

public function boot(): void
{
    Atrium::screens()
        // A tab on one screen, opened with ?tab=acme.invoices.
        ->tab('crm.customer', TabDefinition::make('acme.invoices')
            ->label('Invoices')
            ->icon('i-lucide-banknote')
            ->permission('acme.invoices.view')
            ->resolve(fn (?Model $record, Screen $screen): array => [
                'invoices' => InvoiceResource::collection(Invoice::forCustomer($record)->latest()->get()),
            ]))

        // A section in one slot of one screen, rendered by another component key.
        ->section('crm.customer', 'aside', SectionDefinition::make('acme.balance')
            ->component('acme.balance-card')
            ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $request->user()?->can('view', $record) === true)
            ->resolve(fn (?Model $record, Screen $screen): array => ['balance' => Balance::of($record)]))

        // A row section: sent once per row of a list screen, with the row as $record.
        ->section('crm.customers', 'row.actions', SectionDefinition::make('acme.row-balance')
            ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $record instanceof Customer))

        // A wildcard section: every screen that declares the slot. Return early.
        ->section('*', 'aside', SectionDefinition::make('acme.notes')
            ->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => $screen->kind === Screen::DETAIL
                && $record !== null
                && $request->user()?->can('acme.notes', $record) === true));
}
```

```ts
// The module's entry: one component per key.
export default defineAtriumModule({
  key: 'acme',
  extensions: {
    'acme.invoices': InvoicesTab,
    'acme.balance-card': BalanceCard,
    'acme.row-balance': RowBalance,
    'acme.notes': Notes,
  },
})
```

- **Targets.** An exact screen key (`crm.customer`), every screen of one package (`{package}.*`, such as `crm.*`), or every screen (`*`). A `*` tab joins every declared screen; a `*` section joins every screen declaring its slot. A section on a slot the screen does not declare is never sent and its closures never run, and a registration for a screen no installed package declares is kept and never sent, with no error.
- **Keys.** Prefix every key with your vendor, as `vendor.key` (`acme.invoices`). Keys go into `?tab=` and URLs, and match `^[a-z0-9][a-z0-9._-]*$`. A registered tab may not reuse a built-in tab key (`overview` included): it is skipped and reported.
- **Rendering.** `component()` defaults to the extension key; set it to share one Vue component between keys. The component receives the resolver's data as its `data` prop, and the screen's record as `record`.
- **Who sees it.** Extensions are hidden by default. One shows only when its `permission()` passes the screen's `access` closure, its `authorize()` closure returns `true`, both pass when it has both, or it is `public()`. A screen without an `access` closure hides every `permission()` extension. An `authorize()` that throws counts as a denial and is reported once per request.

### Closures and evaluation order

Every closure receives the `Screen` last:

```php
->authorize(fn (Request $request, ?Model $record, Screen $screen): bool => ...)
->resolve(fn (?Model $record, Screen $screen): array => [...])
```

`$record` is the screen's record (null on screens without one), or the row inside a row slot.

1. The host authorizes the request itself. Nothing of yours runs for a screen the viewer may not open.
2. The host resolves the screen. Each registered tab's visibility is checked, then each section's for each slot that is sent, once per row in a row slot.
3. Resolvers run only for what is sent: the open registered tab and each visible section in a sent slot. Answers and data are remembered for the request, per screen, slot, extension and record.

Wildcard and row-slot closures run on every matching screen or row, so keep them cheap: return early on `$screen->key` or `$screen->kind` before any query.

### Opening tabs

A tab opens through `?tab={key}`. An absent or unknown key opens the host's default tab with a 200. A registered tab the viewer cannot see answers 403. That 403-versus-200 difference reveals which tab keys exist, which is accepted: never put anything secret in a key. Only the open tab's data is resolved; the front end asks for another tab's with `?tab=`.

The tab bar shows only when two or more tabs are visible. A screen with no built-in tabs gets one, `overview`, holding the page. Registered tabs follow the built-in ones (exact registrations first, then wildcard ones, each in registration order) and are never the default. Built-in labels come from the host; Atrium translates nothing.

A host that leaves out a built-in tab the viewer may not open still reserves its key with `$screen->reserve('salaries')`: a registered tab using a reserved key is skipped and reported, as for a built-in key, so it shows to no one. Reserved keys are never sent, and `?tab=` naming one opens the default tab with a 200. They match the same key pattern; an invalid one throws.

### What is sent around an open registered tab

The tab's panel replaces the host's page content. `header.actions` is always sent; `before`, `after`, `aside` and row slots are sent only while a built-in tab is open.

A tab or section whose resolver fails follows the rule in [Data sent to the client](#data-sent-to-the-client): outside `local` and `testing` it is sent with `data: null` and an `error`, the rest of the screen answers 200, and the front end shows an error card.

A section renders inside the host's page, but it writes through your own routes and your own authorization: forms in it post to your plugin's routes, and your requests authorize them. The host only decided who may open the screen.

### Duplicates

- **The same key twice on one target** (the same target string, and for sections the same slot): registration throws `InvalidArgumentException` naming the key and the target in the `local` and `testing` environments. In production, and any other environment, it reports the exception once through `report()`, skips the later registration and keeps the first, rather than taking down every route and command from `boot()`.
- **The same key on one screen through different targets**: the more specific target wins: the exact key, then `{package}.*`, then `*`. Each less specific duplicate is skipped and reported once per request.

### Declaring a screen

A host declares a screen per request with `Screen::standard()`, which gives the standard slots: `header.actions`, `before` and `after`, plus `aside` on a `detail` screen or the row slot `row.actions` on a `list` screen. Add more with `slots()` and `rowSlots()`. Resolve it only after your own authorization, and send it with `ResolvedScreenResource` beside your own payload:

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Atrium\Domains\Screens\Data\Screen;
use RefactorCircus\Atrium\Domains\Screens\Http\Resources\ResolvedScreenResource;
use RefactorCircus\Atrium\Domains\Screens\Services\ScreenExtensions;

// In the request behind GET plugins/acme/invoices/{invoice}, after authorize().
public function persist(): JsonResponse
{
    $screen = Screen::standard('acme.invoice', Screen::DETAIL)
        ->record($this->invoice)
        ->tabs([
            ['key' => 'details', 'label' => __('Details'), 'icon' => 'i-lucide-file-text'],
            ['key' => 'payments', 'label' => __('Payments'), 'icon' => 'i-lucide-banknote'],
        ])
        ->access(fn (string $permission, Request $request, ?Model $record): bool => Gate::forUser($request->user())
            ->allows($permission, $record ? [$record] : []));

    $resolved = app(ScreenExtensions::class)->resolve($screen, $this);

    return InvoiceResource::make($this->invoice)
        ->additional(['screen' => ResolvedScreenResource::make($resolved)->resolve($this)])
        ->response();
}
```

The screen payload is `{key, kind, open_tab, tabs, sections, rows}`. Render it in your module's page with the SDK's `<AtriumScreen :screen="screen" :record="invoice">`, which draws the tabs and every slot's sections and puts your own content for a built-in tab in its default slot; `<AtriumSections :screen="screen" name="row.actions">` renders one slot on its own. On a list screen, pass the rows to `ResolvedScreenResource::make($resolved)->withRows($rows)`, and each row's row-slot sections are sent under `rows`, by row key.

### Packages know nothing of each other

Atrium requires [Keystone](https://github.com/Refactor-Circus/Keystone) and [Keen](https://github.com/Refactor-Circus/Keen) among the suite's packages (Keen records Atrium's changes and serves its history); every other suite package is a `suggest`, never a requirement, and a package's Atrium UI loads only when Atrium is installed. So a package's code never names another package's screens. It ships editable defaults in its own config instead, and the application changes or empties the list:

```php
// config/acme.php
'atrium' => [
    'screens' => [
        // The target screen => 'tab', or the slot to add a section to.
        'crm.customer' => 'tab',
        'crm.contact' => 'aside',
    ],
],
```

```php
// AcmeServiceProvider::boot(); Atrium is suggested, so it may be missing.
if (class_exists(Atrium::class)) {
    foreach (config('acme.atrium.screens', []) as $target => $slot) {
        $slot === 'tab'
            ? Atrium::screens()->tab($target, $this->invoicesTab())
            : Atrium::screens()->section($target, $slot, $this->balanceSection());
    }
}
```

A default takes effect only when its target screen exists: a registration for a screen nobody declares is never sent.

The suite's own packages follow the same rule from the other side: in v2 they ship no Atrium code at all, and Atrium's [Suite integrations](#suite-integrations) carry their cross-package defaults in `atrium.integrations`.

### Testing

Registrations made in a test would otherwise outlive it. Use `RefactorCircus\Atrium\Testing\ResetsScreenExtensions` on your test case: it snapshots the registry once the application has booted, keeping every provider's `boot()` registrations, and restores the snapshot after each test.

```php
uses(TestCase::class, ResetsScreenExtensions::class)->in('Feature');
```

## Suite integrations

Atrium hosts the front ends of the Refactor Circus suite: Cortex, Guardian, Impex, Keen, PennantPlus, Polycart, Roster and Showroom. In v2 each of those packages ships only its JSON API and MCP server, with a committed `openapi.json` and a generated client. Their pages, widgets, settings panels, search sources and navigation are shown in Atrium: each package declares them as data in its integration manifest, and its front-end module renders them and calls the package's own API from the browser, signed like every Atrium request. Each package ships its own module and manifest ([MODULES.md](MODULES.md)): its `atrium/` folder, built into a committed `dist/atrium/` (with `dist/atrium/integration.json`) and declared in its `composer.json` under `extra.atrium`, so installing the package is all it takes.

Atrium has no PHP of any package and never loads a package's classes, models or actions for an integration. Among the suite packages its `composer.json` requires `refactor-circus/keystone` and `refactor-circus/keen`, and one file names Keen: `AtriumServiceProvider` gives Keen Atrium's history rule (see [Permissions](#permissions)). Install the packages you want; the rest stay out of the way. `config/atrium.php` lists no package: everything below is an override under `atrium.integrations.{pkg}`, and the defaults come from each package's manifest.

### Integration manifests

A manifest (`integration.json`) holds a package's label, nav items, widgets, settings panel, search sources, screens (with their front-end paths), feature flag names and the tabs and sections it adds to other packages' screens. Atrium checks it against the schema the SDK publishes (`@refactor-circus/atrium/schema/integration.schema.json`, `ui/sdk/schema/` here) and throws `InvalidIntegrationException`, naming the file and the JSON pointer, when it does not fit. Values the host configures are read from config when the integration registers (only the package's own `{pkg}.*` and `atrium.integrations.{pkg}.*`). Labels are plain English passed through `__()`, so translate them in your `lang/{locale}.json`:

```json
{ "Carts": "Warenkörbe" }
```

Atrium finds a manifest in each installed package that ships one (`extra.atrium.integration`, default `dist/atrium/integration.json`, cached by `php artisan atrium:discover`), in a module folder you add with `Atrium::module($path)`, or registers your own, manifest-only integration:

```php
use RefactorCircus\Atrium\Facades\Atrium;

Atrium::integration(base_path('atrium/integration.json'));
// or an array of the same JSON
```

A later source wins for its key: `Atrium::integration()` over `Atrium::module()` over an installed package.

### Detection and `enabled`

An integration registers at boot when both hold:

- Atrium finds its manifest (above), and
- `atrium.integrations.{pkg}.enabled` is true (the default). It is read as a boolean, so `"false"` from an env file turns it off.

```php
// config/atrium.php
'integrations' => [
    'polycart' => ['enabled' => env('ATRIUM_POLYCART', true)],
],
```

Set `enabled` to `false` to keep a package installed (its API and MCP server still answer) while hiding it from Atrium.

### The API base

The front end calls each package where its API is served:

- a non-empty `atrium.integrations.{pkg}.api_base` wins: a path such as `/cortex/api`, or an absolute URL for a package served from another host;
- otherwise `/` plus the package's own `{pkg}.routes.prefix`, while `{pkg}.routes.enabled` is true.

When neither applies, the integration does not register, and Atrium logs one `warning` per process naming `{pkg}.routes.enabled` and `atrium.integrations.{pkg}.api_base`.

Every suite package serves its API by default (`{pkg}.routes.enabled`: `guardian.routes.enabled`, `polycart.routes.enabled`, `roster.routes.enabled` and the rest are on since the suite's 2.1 releases), behind Passport's `auth:api`. Keep an authentication middleware in each package's `routes.middleware` (swap in `auth:sanctum` to use Sanctum); a package whose API you turn off keeps its integration away:

```php
// config/polycart.php (and every suite package alike)
'routes' => [
    'enabled' => filter_var(env('POLYCART_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'middleware' => ['api', 'auth:api'],
],
```

The package APIs answer with their own authorization, so a user Atrium lets in still sees only what each package's policies allow. Cookie auth across origins needs the package prefixes in your CORS `paths` as well.

The page's boot data and the shell send each integration's `api_base`. A module's client gets it from `atriumClientOptions(key)` (`{ baseUrl, fetch }`, used by `useAtriumIntegration()`): an absolute URL is used as it is, and a path is resolved against the origin of Atrium's own API base when that is absolute, and against the page's origin otherwise. A host serving a package elsewhere sets `atrium.integrations.{pkg}.api_base`; there is no front-end setting to override.

### Feature flags (Pennant)

An integration is active for a request only when every name in its manifest's `features` is active (the suite's manifests name `{pkg}.atrium`), or in `atrium.integrations.{pkg}.features`, which replaces the list.

- With [Laravel Pennant](https://laravel.com/docs/pennant) installed, each name resolves through `Feature::for($user)->active($name)`, so you can turn an integration off for everyone or per user. Atrium defines a manifest's own names as on until you define them; a name only your config lists reads as off until you define it:

  ```php
  use Laravel\Pennant\Feature;

  Feature::for($user)->deactivate('polycart.atrium');   // one user
  Feature::deactivateForEveryone('polycart.atrium');   // everyone
  ```

- Without Pennant every flag is on. An empty `features` list always shows the integration; list your own feature names to gate it on them.

An inactive integration is listed in the shell with `active: false`, and none of its navigation, widgets, settings panel or search sources is sent; `atrium.widgets.index` leaves its widgets out, and `atrium.screens.show` answers 404 for its screens. These flags are separate from plugin features, which go through `Atrium::resolveFeaturesUsing()`.

### Cross-package hooks

Some integrations add a tab or section to another's screens, declared in the manifest of the package whose API the tab calls. Each hook registers only while both of its integrations are registered, and follows both their flags. Its default placement is in its manifest (they keep v1's); set the key to move it, as a whole (a map you set replaces the manifest's map):

```php
'integrations' => [
    'cortex' => [
        // atrium.integrations.cortex.redirect_domains.screens: Cortex's redirect domains
        // on Roster screens, as the `cortex.mcp` tab or a `cortex.redirect-domains` section.
        'redirect_domains' => ['screens' => ['roster.organization' => 'tab', 'roster.user' => 'aside']],
    ],
    'impex' => [
        // atrium.integrations.impex.run_link.screens: the `impex.run-link` row section.
        'run_link' => ['screens' => ['showroom.transfers' => 'row.actions']],
    ],
    'keen' => [
        // atrium.integrations.keen.history: the `keen.history` section, the
        // `keen.activity` tab and the History nav item.
        'history' => [
            'screens' => ['*'],
            'slot' => 'after',
            'exclude' => ['keen.*', 'atrium.*'],
            'tabs' => ['roster.organization' => ['scope' => true]],
            'nav' => [
                'enabled' => true,
                'sort' => 90,
                'exclude' => [],
                'groups' => ['showroom' => 'showroom', 'pennantplus' => 'pennantplus'],
            ],
        ],
    ],
    'guardian' => [
        // atrium.integrations.guardian.screens: Guardian's tabs and sections on Roster's
        // screens. A plain value is a tab; a `slot => key` entry is a section.
        'screens' => [
            'roster.organization' => ['guardian.access', 'guardian.sso', 'guardian.scim'],
            'roster.user' => ['guardian.access', 'guardian.user-security', 'aside' => 'guardian.sso-identities'],
        ],
    ],
    'showroom' => [
        // atrium.integrations.showroom.transfers.flow_prefix: the Impex flows
        // Showroom's transfers screen lists, by name prefix.
        'transfers' => ['flow_prefix' => 'showroom:'],
    ],
],
```

A target is a screen key (`roster.user`), `{package}.*` or `*`, and a slot must be a valid slot name. An invalid one throws `InvalidArgumentException` in `local` and `testing`, and is reported and skipped anywhere else. `keen.history.nav.groups` values name Atrium nav groups. Guardian also reads `atrium.integrations.guardian.scope_types` (`['organization' => null, 'team' => null]`; a null value reads `guardian.adopt.scope_types.{key}`).

### The module routes

Each integration's module declares its pages in `routes` (the package's `atrium/src/routes.ts`, pages in `atrium/src/pages`), under its key, so their paths start with `/{pkg}/` and mirror the v1 URLs without the `atrium` prefix. Route names follow the file layout the pages had (`/impex/runs/:run` is `impex-runs-run`), and the screen declarations and links use them:

| Integration | Pages |
| --- | --- |
| Cortex | `/cortex/virtual-agents`, `/cortex/concrete-agents`, `/cortex/tools`, `/cortex/servers`, `/cortex/redirect-domains`, `/cortex/run` and their detail pages |
| Guardian | `/guardian/security`, `/guardian/roles`, `/guardian/permissions`, `/guardian/role-assignments`, `/guardian/users/:user`, `/guardian/security-events`, `/guardian/lockouts`, `/guardian/ip-rules`, `/guardian/two-factor-policies`, `/guardian/password-policy`, `/guardian/sso-connections/:connection`, and the shell-less `/guardian/two-factor/challenge` and `/guardian/two-factor/setup` |
| Impex | `/impex/runs`, `/impex/flows`, `/impex/messages`, `/impex/channels`, `/impex/subscriptions` and their detail pages |
| Keen | `/keen/entries`, `/keen/entries/:entry` and `/keen/history/:package` |
| PennantPlus | `/pennantplus/features` |
| Polycart | `/polycart/carts`, `/polycart/carts/:cart` and `/polycart/types` |
| Roster | `/roster/users`, `/roster/organizations`, `/roster/impersonations`, `/roster/transfers`, their detail pages, and the public `/roster/invitations/:token` |
| Showroom | `/showroom/products`, `/showroom/product-models`, `/showroom/families`, `/showroom/attributes`, `/showroom/categories`, `/showroom/channels`, `/showroom/owners`, `/showroom/flags`, `/showroom/assets`, `/showroom/transfers` and the rest of its 27 screens |

- Every screen keeps its v1 key, so host extensions registered on `roster.organization` or `showroom.product` still attach. A page fetches its tabs and sections from `atrium.screens.show` (`GET screens/{screen}?record=&tab=`), which serves the screen's extensions without Atrium loading the record.
- On a `/{pkg}/` path whose integration is not active in the shell, the front end renders `<AtriumIntegrationUnavailable>` (not installed, disabled or flagged off) and calls nothing.
- `/roster/invitations/:token` is a public page (`meta: { atrium: { public: true } }` on its route): it loads no shell, and a 401 there never reloads the page or calls `onUnauthorized()` until the visitor accepts or declines.
- Override any page from your application's own module by registering a route with the same name and the same path: `router.addRoute()` replaces a route of that name, and the application's scripts install after every package's.

### Each package's client

Each module calls its package's API through the package's own generated client (`client/` in the package, from its committed `openapi.json`), so a package's API and its module change together. `useAtriumIntegration(key)` returns `{ active, apiBase, client }`, where `client` is an `openapi-fetch` client typed by the package's `schema.d.ts` (each module declares its `paths` once on `AtriumIntegrationPaths`, in `src/env.d.ts`) and signed like every Atrium request. A module with a client factory of its own passes it instead: `useAtriumIntegration('roster', createRosterClient)`, or `createRosterClient(atriumClientOptions('roster')!)` (D-083). Atrium vendors no package's client (D-089).

### Atrium's own OpenAPI document and client

Atrium's API has its own `openapi.json` at the repository root (OpenAPI 3.1, one operation per `atrium.*` route, `operationId` the route name), and the SDK's `ui/sdk/src/client/schema.d.ts` is generated from it:

```bash
composer openapi:export      # rewrite openapi.json from the routes and resources
pnpm -C ui generate:client   # regenerate ui/sdk/src/client/schema.d.ts
```

`tests/Feature/OpenApiTest.php` fails when either file is stale, naming both commands. `useAtriumClient()` returns an `openapi-fetch` client for Atrium's API, signed like every Atrium request; `useAtriumApi()` keeps working.

### Guardian

[refactor-circus/guardian](https://github.com/Refactor-Circus/Guardian) is the suite's security package, and Atrium hosts its screens: the current user's security settings (`/guardian/security`), roles, permissions and role assignments (which moved from Roster), one user's security (`/guardian/users/:user`), the security log, lockouts, IP rules, two-factor policies, the password policy, SSO connections and SCIM tokens. All of them sit in one "Security" nav group.

**Its API, behind your auth.** Guardian serves its API by default (`guardian.routes.enabled`), behind its authentication middleware, as above; with it off, the integration stays away (with one warning). Its API base is then `/` plus `guardian.routes.prefix` (`/guardian`). The integration registers whether or not Roster is installed; only its hooks on Roster's screens need Roster.

**Scope types.** Scoped roles, assignments and two-factor policies name a scope by the morph type Guardian stores. `atrium.integrations.guardian.scope_types` maps each scope key to it:

```php
'guardian' => [
    'scope_types' => [
        'organization' => null, // null: read guardian.adopt.scope_types.organization
        'team' => null,
    ],
],
```

A `null` value resolves to `guardian.adopt.scope_types.{key}`; a value that does not resolve to a non-empty string is dropped, and the front end offers no scope it cannot name. While `organization` does not resolve, the `guardian.access` tab is left off `roster.organization`, and Atrium logs one warning naming `atrium.integrations.guardian.scope_types`.

**Two-factor and sessions.** Guardian's `guardian.two-factor` and `guardian.session` middleware can go on Atrium's route group (`atrium.routes.middleware`, before `Authorize`) and on each package's API group. A user who still owes a second factor then gets Guardian's 403, whose JSON `code` is `two_factor_challenge_required` or `two_factor_enrollment_required`, and Guardian's module sends them to `/guardian/two-factor/challenge` or `/guardian/two-factor/setup` with a guarded `redirect` back. Both pages are shell-less (their routes carry `meta: { atrium: { public: true } }`, rendered in the public layout): they load no shell and reach Guardian through a client of their own (the page's boot data, a loaded shell's `api_base`, or `/guardian`). A response carrying `Guardian-Two-Factor-Deadline` shows an app-wide notice with the enrolment deadline. On split hosts, expose that header through CORS so the browser can read it:

```php
// config/cors.php
'exposed_headers' => ['Guardian-Two-Factor-Deadline'],
```

**API tokens.** The security page issues and revokes personal API tokens through Guardian's token driver, `guardian.tokens.driver` (`sanctum`, `passport` or your own `TokenDriver`). With no driver the token routes answer 501, and the page shows "API tokens are not enabled" with no form; `guardian.user` hides its tokens block. A token's plain value shows once and is never stored.

**Passkeys** need `web-auth/webauthn-lib` installed in the host (without it Guardian's passkey routes answer 501 and the front end hides the passkey controls), HTTPS, and a `guardian.two_factor.passkeys.rp_id` that matches the page's host: WebAuthn binds a passkey to that relying party, so a front end on another host cannot register or use one.

**Hooks on Roster's screens.** `atrium.integrations.guardian.screens` places Guardian's tabs and sections, as Guardian v1's `guardian.atrium.screens` did (a plain value is a tab, a `slot => key` entry a section); the defaults are in the hooks block above. `guardian.access` lists and assigns roles in the organization's scope, or the user's own; `guardian.user-security` shows a user's sessions, tokens, events and the two-factor reset; `guardian.sso` and `guardian.scim` manage an organization's SSO connections and SCIM tokens, whose base URL uses `guardian.scim.prefix`; and `guardian.sso-identities` lists a user's linked identities. Each is placed only while Guardian and Roster are both registered and active.

**Response handlers.** Guardian's redirect is one response handler, registered in its module's `responseHandlers` (`guardian.two-factor`). Any module can register one, keyed `(response, request) => void`, or call `useAtrium().responseHandler(key, handler)` from its `setup()`: every integration client, `useAtriumClient()` and `useAtriumApi()` pass each response to every handler, in registration order, before the caller sees it. A handler gets its own copy of the response, and one that throws is logged and skipped. `useAtrium().notify(key, notice)` shows an app-wide notice, as Guardian's deadline does.

```ts
export default defineAtriumModule({
  key: 'my-app',
  responseHandlers: {
    'my-app.maintenance': (response) => {
      if (response.status === 503) {
        navigateTo('/maintenance')
      }
    },
  },
})
```

### Parity with v1

The integrations port v1's screens, with three departures, each listed in the CHANGELOG:

- **No permission-filtered navigation (D-031).** Integration nav items show to everyone `atrium.view` admits while the integration is active. A screen shows a no-access state on the package's 403, a widget a no-access card, and a search source is dropped. Use the feature flags above to hide a whole integration from someone.
- **Operator mode is gone (D-032).** `impex.atrium.show_all` and `polycart.atrium.show_all` have no v2 API, so every list shows what the package API returns for the signed-in user.
- **Actions without a v2 route are left out (D-032).** Each is named in a `// Not ported (D-032)` comment in the package's module (`atrium/src/atrium.ts`, or the area's index page for Roster and Showroom) and in the CHANGELOG.

The Feature flags screen of [refactor-circus/pennantplus](https://github.com/Refactor-Circus/PennantPlus) is the PennantPlus integration's `/pennantplus/features` page.

## Widgets are offered, never placed

Returning a `WidgetDefinition` makes a widget *available* in the widget picker. It does not put it on anyone's dashboard. Only a user adding it does that.

Users keep as many dashboards as they like. Each dashboard belongs to one user, who can share it with other users (or teams, roles, any audience the host defines); a global dashboard belongs to no one and everyone sees it (see [Sharing and global dashboards](#sharing-and-global-dashboards)). Dashboards are named by their `uuid` in every route, input and payload (D-006). Reading never creates one: a user with no dashboard they may view gets 404 from `GET dashboard`, and the front end creates their first with `POST dashboards`.

Each placement has a `uuid`. A widget that is slow to resolve can be marked `->lazy()`: the dashboard is sent without its `data`, and the front end fetches it afterwards from `atrium.dashboards.widgets.show` (`GET dashboards/{dashboard:uuid}/widgets/{widget:uuid}`), behind the same gate and policies. A lazy widget's failure affects only its own response.

When a plugin is uninstalled, its placements are kept and sent with `component: null` (an orphan), and the front end says the widget is unavailable. A layout save never deletes an orphan, so a plugin that is disabled for a while gets its widgets back.

A layout save (`PUT dashboards/{dashboard:uuid}/layout`) sends the full layout: placements are identified by `uuid`, a placement without one is new, and a placement left out is deleted. Every dashboard has a `version` that each layout or dashboard update increments; both requests send the `version` they were made from, and a stale one gets 409 and changes nothing, so the front end reloads the dashboard and tells the user.

Widgets render as the user viewing the dashboard, not as its owner: a widget's `authorize()` and its integration's flags are asked for the viewer, and a placement the viewer may not use is hidden from them.

## Sharing and global dashboards

A dashboard is one of three kinds to a user, sent as its `permission`:

- **`owner`**: their own. They may do anything with it: rename, lay out, change placement settings, delete, share and unshare.
- **`edit`**: shared with one of their audiences with `edit`. They may rename it, lay it out and change its placement settings, but not delete, share or unshare it.
- **`view`**: shared with `view` only, or a global dashboard (below). They may open and clone it.

When several of a user's shares reach one dashboard, the strongest wins. A dashboard a user may not view answers 404, never 403, on every route and MCP tool, so its uuid reveals nothing. The payload says which kind it is: `is_global`, `owned` (a boolean for the current user) and `permission`.

### Shares

The owner shares a dashboard from the dashboard switcher's share dialog, or through the API:

| Name | Method and path | Does |
| --- | --- | --- |
| `atrium.dashboards.shares.index` | `GET dashboards/{dashboard:uuid}/shares` | The dashboard's shares |
| `atrium.dashboards.shares.store` | `POST dashboards/{dashboard:uuid}/shares` | Shares it with `{audience_type, audience_id, permission, label}`: 201 for a new audience, 200 when that audience already had a share (both `permission` and `label` are replaced, D-014) |
| `atrium.dashboards.shares.update` | `PATCH dashboards/{dashboard:uuid}/shares/{share:uuid}` | Changes one share's `permission` or `label` |
| `atrium.dashboards.shares.destroy` | `DELETE dashboards/{dashboard:uuid}/shares/{share:uuid}` | Removes one share: 204 |

A share is `{uuid, audience_type, audience_id, label, permission}`. `audience_type` is an alias from `atrium.audiences.types`, `audience_id` the audience model's key, `permission` `view` or `edit`, and `label` the name the owner types for it (required; Atrium never derives it from the audience, D-003). Only the owner may list, add, change or remove shares. A refused share is a 422 keyed by its field: an unknown alias (`audience_type`), a key no audience model has (`audience_id`), sharing with yourself (`audience_id`), a global dashboard (`dashboard`), another permission (`permission`), a missing label (`label`). The `audience_id` check lets an owner learn which keys exist, which is accepted.

### Audiences

An audience is anything a dashboard can be shared with. `atrium.audiences.types` maps each alias to its Eloquent model; by default only `user`, the model of your default guard's auth provider (a provider that is not Eloquent, or has no model, throws a clear error at first use). Add your own:

```php
// config/atrium.php
'audiences' => [
    'types' => [
        'user' => null,                 // null: your auth provider's model
        'team' => App\Models\Team::class,
    ],
    'resolver' => App\Atrium\TeamAudienceResolver::class,
],
```

`atrium.audiences.resolver` names the class that says which audiences a user belongs to, implementing `RefactorCircus\Atrium\Contracts\ResolvesAudiences`. The default `UserAudienceResolver` returns the user alone, so team shares need your own:

```php
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Atrium\Contracts\ResolvesAudiences;

final class TeamAudienceResolver implements ResolvesAudiences
{
    /** @return array<string, list<int|string>> */
    public function audiences(Model $user): array
    {
        return [
            'user' => [$user->getKey()],
            'team' => $user->teams()->pluck('id')->all(),
        ];
    }
}
```

A share reaches everyone the resolver puts in its audience, so return only the audiences a user truly belongs to. Atrium asks it once per request (a scoped binding, fresh for every Octane request) however many dashboards it checks. The shares table stores `audience_id` as a string, so integer, uuid and ulid keys all work. Deleting an audience model deletes its shares (each one, so its events fire); a soft delete keeps them until the model is force-deleted.

### Global dashboards

A global dashboard (`is_global: true`) has no owner and every user sees it; it cannot be shared, since it already reaches everyone. Creating one, changing or laying it out, deleting it, and turning any dashboard global or back needs the ability named by `atrium.abilities.manage_global_dashboards` (default `atrium.dashboards.manage-global`, see [Permissions](#permissions)). Until a role store or the Gate grants it, every such request is denied, so grant it to the people you trust to change what everyone sees. With Guardian, give it to a role; without a role store, define it:

```php
Gate::define('atrium.dashboards.manage-global', fn ($user) => $user->is_admin);
```

The `manageAtriumGlobalDashboards` gate (its name before D-019, `Gate::define('manageAtriumGlobalDashboards', ...)`) still grants it while you define it.

For a global dashboard, `owned` is false and `permission` is `edit` for a user with the ability and `view` for anyone else. Sending `is_global` with `atrium.dashboards.store` or `atrium.dashboards.update` sets it. Turning a dashboard global, in one transaction, drops its owner, deletes its shares (their events fire) and clears `is_default`; turning it back makes the user who did it the owner. `is_default` stays per owner and cannot be set on a global dashboard.

### The default dashboard

`atrium.dashboards.default` (`GET dashboard`), and `DashboardManager::current()`, open the user's own `is_default` dashboard; else the first global one by `sort`, then name; else the first dashboard they may view, by `sort`, name, then id. With none, the route answers 404 and the manager returns null.

Only the owner may change a dashboard's `is_default`: a user with an edit share who sends a different value gets a 422 keyed `is_default` (a `validation` error from the MCP tool), since the flag is the owner's.

## Cloning a dashboard

`atrium.dashboards.clone` (`POST dashboards/{dashboard:uuid}/clone`, with an optional `{name}`) copies any dashboard the user may view, from the dashboard switcher or the API. It answers 201 with the new dashboard.

- The copy is the user's own: not global, not their default, with new uuids and `version` 1.
- Every placement is copied with its settings, in one transaction, including placements of widgets that are no longer installed. Shares are not copied.
- The name defaults to `"{name} (copy)"`, shortened to fit the name's maximum length.
- A dashboard the user may not view answers 404.

## Widget settings

A widget can declare the settings its placements take: Laravel validation rules keyed by setting, and default values. Both are optional; a widget without `settings()` accepts any settings, as in v2.

```php
WidgetDefinition::make('billing.revenue')
    ->label('Revenue')
    ->settings([
        'limit' => ['required', 'integer', 'min:1', 'max:50'],
        'currency' => ['string', 'size:3'],
    ])
    ->defaults([
        'limit' => 10,
        'currency' => 'EUR',
    ])
    ->resolve(fn (array $settings) => Invoice::latestRevenue($settings['limit'], $settings['currency']));
```

- **Validated on every save.** Each layout save validates the settings of every placement of an installed widget, merged over the widget's defaults, including placements sent back unchanged: a placement saved before a rule was added fails the save until it is fixed. A failure is a 422 keyed `widgets.{i}.settings.{key}`, where `i` is the placement's index in the request (on MCP, a `validation` error with the same keys). Placements of uninstalled widgets keep their stored settings unchecked.
- **Defaults are merged on read, never stored.** Settings are stored exactly as sent. The defaults are merged in when the placement is sent and when its resolver runs (`WidgetDefinition::settingsFor()`), so changing a default later reaches every placement that never set it.
- **The catalogue.** `atrium.widgets.index` sends each widget's `defaults` as a JSON object (`{}` when there are none) and its `settings` as a list of `{key, required}`, `required` being true when the key's rules hold `required`. The front end shows a settings form per placement in the dashboard's edit mode for widgets that have settings, with the 422's errors beside their fields.

## Theming

Atrium ships six themes, sent in the shell with their design tokens. People pick one from the switcher; the choice is kept in their browser, and the front end applies the theme's tokens as CSS custom properties on `:root`.

| Theme | Look |
|---|---|
| **Atrium** (default) | Indigo on zinc |
| **Harbor** | Teal on slate, softer corners |
| **Sunset** | Orange on warm stone |
| **Forest** | Green on sage |
| **Midnight** | Violet on deep indigo, the roundest corners |
| **Ledger** | Monochrome, near-square corners |

The front end applies a theme's tokens to Nuxt UI: `surface` is the background of panels, menus, fields and the navigation rail (`--ui-bg`), `surface-alt` the muted and elevated backgrounds, `canvas` the deck behind the panels, `on-surface` and `on-surface-strong` the text, `outline` and `outline-strong` the borders, and `primary`, `secondary`, `info`, `success`, `warning` and `danger` Nuxt UI's colours of the same names (`danger` is `error`). Dark mode reads the `-dark` tokens. A token a theme leaves out keeps Atrium's default. The front end sets each token on `:root` both as sent (`--color-primary`, for your own CSS) and as `--atrium-token-primary`, which its stylesheet reads.

The primary colour is the shell's one accent: the lit edge of the current section and page, focus rings, the glow of primary buttons. A brand theme (`primary`, the neutrals and a `radius`) is enough to make the shell the brand's.

Each theme also carries a `layout` (`sidebar` or `top`) for a front end that lays the shell out by theme; Atrium's own uses its rail and section panel for every theme.

### The look: command deck

Atrium's front end is a compact, dark-first flight-deck interface (D-077, D-078): 13px UI text, 28px controls, 34px table rows, glass panels with corner brackets over a moving dot-matrix deck, a luminous navigation spine, statuses as glowing dots, monospaced figures for IDs, counts and times, and a status strip with each integration's live state, the API's latency and a UTC clock. Light mode ("lab white") keeps the same structure on paper panels with ink hairlines. Motion is short and stops when the user asks for reduced motion.

- **Shell.** A slim rail of sections (one per navigation group, labelled on hover and focus) beside a panel listing the chosen section's pages; the top bar shows where you are, ⌘K, the API's live status and version, the theme switcher and colour mode. The panel collapses to the rail alone, whose sections then open their pages in a flyout (remembered per browser). Below `lg` the navigation opens as a drawer from the top bar.
- **⌘K is the way around.** The palette lists the pages you visited lately, every page in the navigation, the search results and the shell's actions (colour mode, each theme).
- **Fonts.** Geist and Geist Mono, bundled from `@fontsource-variable` (no font CDN). An application stylesheet (`Atrium::style()` or `atrium.styles`, loaded after Atrium's) overrides them with `--font-sans`, `--font-mono` and `--default-font-family`, on `:root` or `:root[data-atrium-theme="…"]`.
- **Nuxt UI defaults** (control sizes, panel padding, badges, tables) come from Atrium's theme config, `ui/sdk/vite/ui-config.mjs`. Nuxt UI is compiled once, in Atrium's build, with that theme, and modules share it, so there is no `app.config.ts` to override: retune the look with theme tokens (a theme of your own, or `atrium.theme`) and CSS in an application stylesheet.
- **Shared blocks** for packages and hosts: `<AtriumPageHeader>`, `<AtriumStat>` (with `delta` and a `series` sparkline), `<AtriumState>` (empty, error, locked), `<AtriumErrorCard>` and `<AtriumNoAccess>` (terminal readouts) and `<AtriumStatusBar>`, `<AtriumDetails>` (a record's facts as a compact description list) and `<AtriumSelect>` (a `<USelect>` with a blank item); `<UTable>` takes the deck's look from Atrium's theme, and pages' own `<h1>`, `<h2>`, `<dl>` and `<code>` pick up the deck's type inside the shell. Modules compose Nuxt UI (no raw tables, native selects or filter-bar classes, D-093); `@refactor-circus/atrium/testing` drives it by `data-testid` and guards it with `rawHtmlIn('src')`.

```php
// config/atrium.php
'themes' => [
    'default' => 'atrium',
    'switcher_feature' => \RefactorCircus\Atrium\Domains\Themes\Features\ThemeSwitcherFeature::class,
    'available' => [
        'dusk' => [
            'label' => 'Dusk',
            'swatch' => '#ea580c',
            'radius' => '0.5rem',
            'layout' => 'sidebar', // or 'top'
            'colors' => ['primary' => '#ea580c', 'primary-dark' => '#fb923c'],
        ],
    ],
],
```

Packages register themes in code:

```php
use RefactorCircus\Atrium\Domains\Themes\Data\Theme;
use RefactorCircus\Atrium\Facades\Atrium;

Atrium::theme(Theme::make('grove')->label('Grove')->swatch('#15803d')->icon('i-lucide-trees')->colors([
    'primary' => '#15803d',
    'primary-dark' => '#4ade80',
]));
```

Set the `-dark` tokens as well as the light ones, so dark mode stays readable in your theme. Tokens a theme leaves out keep Atrium's defaults (in `ui/sdk/css/theme.css`, which Atrium's stylesheet, `ui/app/app/assets/atrium.css`, and every module's share).

The switcher shows only when there is more than one theme and the feature named by `switcher_feature` is on, asked through Atrium's feature resolver. By default that is Atrium's `ThemeSwitcherFeature`, a Pennant feature that is on globally until you set its global value, and that every user follows until they are given their own. Once your feature resolver asks Pennant (`Atrium::resolveFeaturesUsing()`, see [Who sees what](#who-sees-what)), you turn it off globally or for particular users with Pennant, or from the PennantPlus integration's feature flags screen (`/pennantplus/features`). Atrium does not require Pennant: with no feature resolver registered every feature is on, so the switcher always shows. Set `switcher_feature` to `null` for the same, or to a feature name of your own. While the switcher is hidden, everyone sees the default theme.

### Retuning the built-in theme

`atrium.theme` overrides tokens of the built-in `atrium` theme without defining a new one; its values are sent in the shell as that theme's properties:

```php
'theme' => [
    'primary' => '#0f766e',
    'on-primary' => '#ffffff',
],
```

## Navigation

Navigation is sent in the shell as sections: pages outside any group (the app's own) first, then one section per group, such as each package's. Each item has a `label`, an `icon`, a `link` (`{path, external}`, see [`client_path`](#client_path)), a `badge` and its `children`. The front end's rail shows the loose pages together as Home first, then one entry per group; the section panel beside it lists the pages of the section holding the current page (or of the one chosen on the rail), and ⌘K lists every page.

Items join a section with `NavItem::group('Billing')`. Describe the group to give its section an icon and a place in the list; otherwise it uses its first page's icon and sorts by its first page:

```php
use RefactorCircus\Atrium\Domains\Navigation\Data\NavGroup;

// In a plugin
public function navigationGroups(): array
{
    return [NavGroup::make('Billing')->icon('i-lucide-banknote')->sort(30)];
}
```

Give nav items an `icon()` (an Iconify name); `icon()` throws `InvalidArgumentException` for anything else, such as inline SVG or `lucide:home`.

### Who sees what

Navigation is filtered per request. An item, a whole group, or a whole plugin can be gated by permissions, by feature flags, or by any callback, and every rule must pass:

```php
use RefactorCircus\Atrium\Domains\Navigation\Data\NavGroup;
use RefactorCircus\Atrium\Domains\Navigation\Data\NavItem;

class BillingPlugin extends Plugin
{
    // Hides the plugin's navigation, widgets, settings, and search, and
    // answers its routes with a 404, while any of these features is off.
    public function features(): array
    {
        return ['billing'];
    }

    // Rules for a whole group. The host application can describe the same
    // group with Atrium::navigationGroup() to override these.
    public function navigationGroups(): array
    {
        return [NavGroup::make('Billing admin')->can('billing.manage')];
    }

    public function navigation(): array
    {
        return [
            NavItem::make('Invoices')
                ->path('/billing/invoices')
                ->can('billing.invoices.view')            // a permission
                ->feature('billing-v2')                   // a feature flag
                ->authorize(fn (Request $request) => ...) // anything else
                ->children([
                    NavItem::make('Refunds')->path('/billing/refunds')->can('billing.refunds.view'),
                ]),
        ];
    }
}
```

Hidden children are removed from their parent, and a parent with no link of its own disappears once all of its children are hidden. A group disappears once it has no visible items.

Atrium has no feature-flag or permission system of its own; it asks resolvers you can replace, typically from a service provider:

```php
use RefactorCircus\Atrium\Facades\Atrium;

// Permissions default to Laravel's Gate. Replace them with any system.
Atrium::resolvePermissionsUsing(fn (string $ability, array $arguments, Request $request): bool =>
    $request->user()?->hasPermission($ability) ?? false);

// Until a resolver is registered every feature is on, so gating is opt-in.
Atrium::resolveFeaturesUsing(fn (string $feature, Request $request): bool =>
    Feature::for($request->user())->active($feature));
```

Register the resolver yourself (refactor-circus/pennantplus v2 no longer registers one; its `pennantplus.atrium.resolve_features` key is gone). Suite integrations have their own flags, which ask Pennant directly (see [Suite integrations](#suite-integrations)). Hiding a link does not protect the data behind it: plugin routes follow the plugin's `features()`, `atrium.feature:billing,billing-v2` guards any other route the same way, and permissions still belong in your routes, requests, or policies.

## Search

A plugin's `search()` returns a `SearchSource`, or a list of them, and the front end's ⌘K palette queries every source the user may see through `atrium.search` (`GET search?q=...`). Return one source per kind of thing the plugin finds: each gets its own `results.per_source`, and classification can choose between them.

```php
use RefactorCircus\Atrium\Domains\Search\Data\SearchResult;
use RefactorCircus\Atrium\Domains\Search\Data\SearchSource;

public function search(): ?SearchSource
{
    return SearchSource::make('invoices')
        ->label('Invoices')
        ->description('Invoices by number, customer, or amount.')
        ->using(fn (string $query) => Invoice::search($query)->take(5)->get()
            ->map(fn (Invoice $invoice) => SearchResult::make($invoice->number, '/billing/invoices/'.$invoice->id)
                ->icon('i-lucide-receipt'))
            ->all());
}
```

Each result's URL is sent as `link: {path, external}` (see [`client_path`](#client_path)).

Sources run with the `Concurrency` driver in `atrium.search.concurrency`: `sync` by default, which runs them one after another inside the request and costs nothing extra for fast sources. Set it to `process` to run them concurrently, each in its own PHP process with its own timeout - worth it for slow sources, but every search then boots the framework once per source - or to null for the application's default. A source that throws is reported and skipped, so one broken plugin never empties the palette. With the `process` or `fork` driver each source runs outside the request: Atrium hands it the signed-in user and the request's root URL (so `route()` and `url()` link to the host the user is on, not `APP_URL`), but nothing else from the request.

Each source gets `atrium.search.timeout` seconds (5 by default), or its own `->timeout(10)`. A source still running then is stopped, reported, and left out, while the others' results are still returned. Only the `process` driver can stop a running source; with `sync` or `fork` the timeout is not enforced.

A source's closures are serialized into the child process, so they must be defined somewhere that process can autoload, such as a plugin class. Closures written inside a Pest test file are scoped to a test class that only exists in the test run, so set `atrium.search.concurrency` to `sync` in tests that register sources that way.

The palette asks for results once a query has `atrium.search.min_length` characters (2 by default, sent in the shell), and the endpoint answers a shorter `q` with 422 before any source runs. A newer keystroke cancels the search in flight, so a slow, stale answer never replaces a newer one.

Without classification every source runs, so `atrium.search.concurrency_limit` caps how many run at once. The rest wait their turn: with the `process` driver the next source starts the moment a running one finishes, and with other drivers sources run in batches of that size. Null runs every source at once.

`atrium.search.results.per_source` (5) caps what one source contributes and `atrium.search.results.total` (20) caps the whole response. Set either to null for no limit.

With [laravel/ai](https://github.com/laravel/ai) installed, set `atrium.search.classification.enabled` to `true` and Atrium classifies each query against the sources' labels and descriptions (with Jev, laravel/ai's default classifier), then only runs the `atrium.search.classification.sources` (3) most likely sources, most likely first. If classification fails, every source runs.

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/atrium.php` | Default | What it covers |
|---|---|---|---|
| `atrium.api` | `routes.enabled` | on | The JSON API |
| `atrium.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `atrium.history.api` | `keen.history.routes` | on | The route that lists this package's history, served through Keen |
| `atrium.history.mcp` | `keen.history.mcp` | on | The history tool on the MCP server |
| `atrium.client` | `client.enabled` | on | The front end, at `atrium.client_path` |
| `atrium.search-classification` | `search.classification.enabled` | off | Choosing the search sources with a model |

`Feature::for(null)->activate('atrium.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('atrium.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it. The front end's prebuilt files (`atrium.assets`) are public and stay served whatever `atrium.client` says; the OAuth routes MCP clients sign in through follow the value of `atrium.mcp` for everyone.

A suite integration also follows its package's own `{pkg}.api` flag: its screens show only to users the API is on for. See [Feature flags (Pennant)](#feature-flags-pennant) for the integrations' other flags.

## The API

Every route sits under `atrium.routes.prefix` and `atrium.routes.middleware`, is named `atrium.*`, and answers JSON. Set `atrium.routes.enabled` to `false` to register none.

| Name | Method and path | Answers |
| --- | --- | --- |
| `atrium.shell` | `GET shell` | The app and user, navigation (each item with its `live` key or null), themes, settings panel summaries, `search` (`min_length`, `per_source` and the client-side `sources`), `integrations`, `locale` and `api_version` |
| `atrium.dashboards.default` | `GET dashboard` | The dashboard to open first (see [The default dashboard](#the-default-dashboard)), or 404 |
| `atrium.dashboards.index` | `GET dashboards` | The dashboards the user may see: their own, every global one, and those shared with them |
| `atrium.dashboards.show` | `GET dashboards/{dashboard:uuid}` | A dashboard with its placements, and `meta.abilities` |
| `atrium.dashboards.store` | `POST dashboards` | 201 and the new dashboard |
| `atrium.dashboards.update` | `PUT dashboards/{dashboard:uuid}` | The renamed dashboard; needs `version` (409 when stale) |
| `atrium.dashboards.destroy` | `DELETE dashboards/{dashboard:uuid}` | 204 |
| `atrium.dashboards.layout` | `PUT dashboards/{dashboard:uuid}/layout` | The dashboard with its new layout; needs `version` (409 when stale) |
| `atrium.dashboards.widgets.show` | `GET dashboards/{dashboard:uuid}/widgets/{widget:uuid}` | One placement with its data (a lazy widget's) |
| `atrium.dashboards.clone` | `POST dashboards/{dashboard:uuid}/clone` | 201 and the user's copy (see [Cloning a dashboard](#cloning-a-dashboard)) |
| `atrium.dashboards.shares.index` | `GET dashboards/{dashboard:uuid}/shares` | The dashboard's shares (see [Shares](#shares)) |
| `atrium.dashboards.shares.store` | `POST dashboards/{dashboard:uuid}/shares` | 201 for a new share, 200 for an existing audience's |
| `atrium.dashboards.shares.update` | `PATCH dashboards/{dashboard:uuid}/shares/{share:uuid}` | The changed share |
| `atrium.dashboards.shares.destroy` | `DELETE dashboards/{dashboard:uuid}/shares/{share:uuid}` | 204 |
| `atrium.widgets.index` | `GET widgets` | The widget catalogue for the picker, with each widget's `defaults` and `settings` |
| `atrium.search` | `GET search?q=` | Search results |
| `atrium.settings.index` | `GET settings` | Settings panel summaries and the `atrium.settings` screen |
| `atrium.settings.show` | `GET settings/{panel}` | One panel with its data and the `atrium.settings-panel` screen |
| `atrium.screens.show` | `GET screens/{screen}` | A suite integration's screen (`?record=`, `?tab=`): its key, kind, path, subject type, record, tabs and sections; 404 for an unknown, undeclared or inactive screen (see [Suite integrations](#suite-integrations)) |

Plugin routes follow, under `plugins/{key}` and named `atrium.plugins.{key}.*`.

### Atrium's history, served by Keen

[Keen](https://github.com/Refactor-Circus/Keen), which Atrium requires, records every dashboard change Atrium makes, and Atrium opts in to one Keen route in this group (Keen 4: `Keen::historyRoutes('atrium')`, while `atrium.keen.history.routes` is on): `GET history` (`GET {atrium.routes.prefix}/history`, so `GET atrium/api/history`), behind `atrium.routes.middleware`, with its MCP twin `list-atrium-history-tool` (see [MCP server](#mcp-server)). It answers Atrium's audit entries, newest first and cursor paginated; `subject_type` with `subject_id` asks for one dashboard's history, and `action`, `per_page` and `cursor` filter and page it. The route is Keen's, not Atrium's API: it is not in `openapi.json`, and Keen documents its payload.

- **Who reads it.** The whole history needs `atrium.audit.view`; one dashboard's history needs that dashboard's `view` policy (see [Permissions](#permissions)). A guest gets 401 and a refused user 403.
- **Turning it off.** Set `atrium.keen.history.routes` (`ATRIUM_KEEN_HISTORY_ROUTES`) or `atrium.keen.history.mcp` (`ATRIUM_KEEN_HISTORY_MCP`) to `false` to drop the route or the tool; both are on by default and read as booleans. Set `atrium.audit.enabled` (`ATRIUM_AUDIT_ENABLED`) to `false` and Keen records none of Atrium's changes, the route answers 404 and the tool is not listed. Keen's `keen.history.enabled` turns history off for every package.
- **Keep `Authorize::class` in `atrium.routes.middleware`**, after your guard: the history route runs behind the same middleware as Atrium's own.

A dashboard is `{uuid, name, is_default, is_global, owned, permission, version, widgets}`; abilities (`update`, `delete`, `share`, `clone`) are in `meta.abilities`, never in the body. Each placement is `{uuid, key, component, title, icon, lazy, grid, settings}` (its settings merged over the widget's defaults), plus `data` when it is not lazy.

## MCP server

Atrium serves an MCP server ([laravel/mcp](https://github.com/laravel/mcp)) with one tool for every `atrium.*` API route, so an AI client can do what the front end does: open and lay out dashboards, share and clone them, search, read settings and screens. It is configured under `atrium.mcp`, in the shape every suite package shares (D-020):

```php
// config/atrium.php
'mcp' => [
    'web' => [
        'enabled' => filter_var(env('ATRIUM_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'route' => 'mcp/atrium',
        'middleware' => ['api', 'auth:api', Authorize::class],
    ],
    'local' => [
        'enabled' => filter_var(env('ATRIUM_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
        'handle' => 'atrium',
    ],
],
```

- **Over HTTP.** `atrium.mcp.web.enabled` is on by default; set `ATRIUM_MCP_WEB_ENABLED=false` to turn it off (read as a boolean, so `"false"` or `"off"` from an env file counts). While it is off, neither the server's route nor the OAuth routes exist.
- **Where it is.** `atrium.mcp.web.route` (default `mcp/atrium`) is the server's URL path on your application, served as the route `atrium.mcp`, so a client connects to `https://your-app.test/mcp/atrium`.
- **Who may use it.** `atrium.mcp.web.middleware` defaults to the `api` group, Passport's guard, then the `atrium.view` ability (`['api', 'auth:api', Authorize::class]`). While the server is on, Atrium also registers laravel/mcp's OAuth discovery and client registration routes (`Mcp::oauthRoutes()`), so an MCP client signs the user in through Passport: run `php artisan passport:install` once, as for the API. Never drop the guard (an authentication middleware) from the middleware, and keep `Authorize::class` last.
- **Locally.** `atrium.mcp.local.enabled` serves the same server over stdio as `php artisan mcp:start atrium` (`atrium.mcp.local.handle`). It is on only while `APP_ENV` is `local` (`ATRIUM_MCP_LOCAL_ENABLED` overrides it), for local development.

Each tool is named after its route, with dots as dashes: `atrium-dashboards-show` for `atrium.dashboards.show`, `atrium-dashboards-shares-store` for `atrium.dashboards.shares.store`. The server offers them through tool search. A tool works as its route does, as the signed-in user: it runs the same `atrium.view` check, finds dashboards by uuid among those the user may view, asks the same policies, validates with the same Data `rules()` and calls the same action or service, so no behaviour lives in a tool.

- **Results.** A tool answers with the route's resource payload as structured content, with an `outputSchema` built from the resource's `schema()`. The shell, search, settings and screen tools send their payload arrays with no `outputSchema`, as their routes have no resource. The destroy and unshare tools answer with a line of text.
- **Errors.** A refusal is an `isError` result with a `code` and a `message`: `forbidden` (403), `not_found` (404), `validation` (422, with `errors` keyed by field, such as `widgets.0.settings.limit`) or `conflict` (409, a stale `version`).
- **Annotations.** Read tools carry `#[IsReadOnly]`; the destroy and unshare tools `#[IsDestructive]`; the update, layout and share-update tools `#[IsIdempotent]`, as does the default-dashboard tool, a read that is also `#[IsReadOnly]`. Clone and share carry none.

`RefactorCircus\Atrium\Testing\Parity::check()` compares the routes with the tools and returns `['missing' => [...], 'stray' => [...]]`; `tests/Feature/Mcp/ParityTest.php` fails when either list is not empty, so a new route cannot ship without its tool. `atrium.app`, `atrium.assets` and `atrium.mcp` itself are excluded, and so is every plugin route (`atrium.plugins.*`, the `Parity::PLUGIN_ROUTES` prefix): those are the plugins' own and need no Atrium tool. A route another package adds to Atrium's group is not Atrium's either: `Parity::owns()` counts a route as Atrium's API only when its controller is under `RefactorCircus\Atrium\` (D-004), so Keen's history route asks for no Atrium tool.

### Atrium's history tool

Atrium offers Keen's `list-atrium-history-tool` on this server while `atrium.keen.history.mcp` is on (`Keen::historyTools('atrium')` in `AtriumServer::createContext()`): Atrium's history, with the filters, the authorization and the entries of Keen's `GET history` route (see [Atrium's history, served by Keen](#atriums-history-served-by-keen)). It needs `atrium.audit.view` for the whole history, or the dashboard's `view` policy for one dashboard's, and is not listed while `atrium.audit.enabled` is off. A refused call answers `Unauthorized.`.

### Cortex agents

With [refactor-circus/cortex](https://github.com/Refactor-Circus/Cortex) 3 installed, Cortex offers this server to its agents while `atrium.cortex.enabled` is on (D-001). Each tool then runs as the user the agent acts for, with its route's authorization. Atrium does not require Cortex; the switch does nothing without it.

```php
// config/atrium.php
'cortex' => [
    'enabled' => filter_var(env('ATRIUM_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
],
```

It is on by default. Besides reading dashboards, agents can then reach the tools that write and share them: `atrium-dashboards-store`, `atrium-dashboards-update`, `atrium-dashboards-destroy`, `atrium-dashboards-layout`, `atrium-dashboards-clone`, `atrium-dashboards-shares-store`, `atrium-dashboards-shares-update` and `atrium-dashboards-shares-destroy`. Set `ATRIUM_CORTEX_ENABLED=false` (read as a boolean) if agents should not change or share dashboards.

## Events

Atrium announces everything it does, so a host application can react without patching the package. It fires two families of events, and every event uses `Dispatchable` and `SerializesModels`, so queued listeners work.

### Model events

`DashboardModel`, `DashboardWidgetModel` and `DashboardShareModel` fire a class-based event for every Eloquent hook: `retrieved`, `creating`, `created`, `updating`, `updated`, `saving`, `saved`, `deleting`, `deleted`, and `replicating`. They live beside the models in `RefactorCircus\Atrium\Domains\Dashboard\Events` and are named `{Entity}{Hook}Event`, such as `DashboardCreatingEvent`, `DashboardWidgetDeletedEvent` or `DashboardShareDeletedEvent`. The model is a typed property (`$event->dashboard`, `$event->widget`, `$event->share`) and is also available as `$event->model()`, alongside `$event->hook()`.

```php
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardSavingEvent;

Event::listen(DashboardSavingEvent::class, function (DashboardSavingEvent $event) {
    $event->dashboard->name = trim($event->dashboard->name);
});
```

They fire synchronously, as Eloquent's own events do, so a `creating`, `updating`, `saving` or `deleting` listener that returns `false` stops the write. A subclass of a package model, such as your `TeamDashboard extends DashboardModel`, fires the `Dashboard*` events. The mapping comes from the `RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents` trait; entries a subclass declares on `$dispatchesEvents` win over the derived ones.

### Action events

Every action dispatches a start event before it does any work, carrying the input (the action's Data object), and a finish event once it succeeds, carrying the result:

| Action | Start event (carries) | Finish event (carries) |
| --- | --- | --- |
| `CreateDashboardAction` | `DashboardCreatingActionEvent` (`data`, `owner`) | `DashboardCreatedActionEvent` (`dashboard`) |
| `UpdateDashboardAction` | `DashboardUpdatingActionEvent` (`dashboard`, `data`) | `DashboardUpdatedActionEvent` (`dashboard`) |
| `DeleteDashboardAction` | `DashboardDeletingActionEvent` (`dashboard`) | `DashboardDeletedActionEvent` (`dashboard`) |
| `SaveDashboardLayoutAction` | `DashboardLayoutSavingActionEvent` (`dashboard`, `data`) | `DashboardLayoutSavedActionEvent` (`dashboard`, `widgetKeys`) |
| `ShareDashboardAction` | `DashboardSharingActionEvent` (`dashboard`, `data`) | `DashboardSharedActionEvent` (`share`) |
| `UpdateDashboardShareAction` | `DashboardShareUpdatingActionEvent` (`share`, `data`) | `DashboardShareUpdatedActionEvent` (`share`) |
| `UnshareDashboardAction` | `DashboardUnsharingActionEvent` (`share`) | `DashboardUnsharedActionEvent` (`share`) |
| `CloneDashboardAction` | `DashboardCloningActionEvent` (`dashboard`, `data`, `actor`) | `DashboardClonedActionEvent` (`dashboard`, the copy, and `source`) |

```php
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardLayoutSavedActionEvent;

Event::listen(DashboardLayoutSavedActionEvent::class, function (DashboardLayoutSavedActionEvent $event) {
    // $event->dashboard, $event->widgetKeys
});
```

Start events fire immediately. Finish events wait for the surrounding transaction to commit (`ShouldDispatchAfterCommit`), and do not fire at all when it rolls back or the action throws.

### Listening to a whole family

Each family implements an interface from `RefactorCircus\Keystone\Contracts`, and Laravel delivers an event to listeners of the interfaces it implements:

| Interface | Receives |
| --- | --- |
| `ModelLifecycleEvent` | every model event |
| `ActionStartingEvent` | every action start |
| `ActionFinishedEvent` | every action finish |

```php
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

Event::listen(ActionFinishedEvent::class, fn (ActionFinishedEvent $event) => Log::info(class_basename($event)));
```

Reach for action events for business side effects such as notifications and integrations. Use model events for data concerns such as auditing and derived columns. When testing, fake only the events you assert on: a bare `Event::fake()` also stops every model event listener, the share cleanup included.

## Authorization

Access is checked in two layers:

1. **The dashboard gate.** The `Authorize` middleware checks `config('atrium.gate')` (`atrium.view` by default, see [Permissions](#permissions)) on every Atrium and plugin route and the MCP server, after your guard (see [Authentication](#authentication)).
2. **Model policies.** Every dashboard request is then checked against the policy registered for the model it touches, from `config('atrium.policies')`:

| Endpoint | Request | Ability |
| --- | --- | --- |
| `POST dashboards` | `StoreDashboardRequest` | `create` on `DashboardModel::class`, and `manageGlobal` for a global one |
| `PUT dashboards/{dashboard:uuid}` | `UpdateDashboardRequest` | `update` on the dashboard, and `manageGlobal` when `is_global` changes |
| `DELETE dashboards/{dashboard:uuid}` | `DeleteDashboardRequest` | `delete` on the dashboard |
| `PUT dashboards/{dashboard:uuid}/layout` | `SaveDashboardLayoutRequest` | `update` on the dashboard, `delete` on each placement it removes, and `create` on `DashboardWidgetModel::class` when it places any |
| `POST dashboards/{dashboard:uuid}/clone` | `CloneDashboardRequest` | `clone` on the dashboard |
| `dashboards/{dashboard:uuid}/shares` (all four) | `IndexDashboardShareRequest` and the rest | `share` on the dashboard, through `DashboardSharePolicy` |

A dashboard the user may not `view` is never found: its uuid answers 404 before any ability is asked. A dashboard response's `meta.abilities` says whether the user may `update`, `delete`, `share` and `clone` it, asked through the same policies, so the front end shows only the controls that would succeed.

The bundled `DashboardPolicy` follows [Sharing and global dashboards](#sharing-and-global-dashboards): the owner may do anything; an `edit` share may update; anyone who may view may clone; a global dashboard is managed through the `atrium.dashboards.manage-global` ability (or the `manageAtriumGlobalDashboards` gate (its name before D-019)); everything else is refused, guests included. `DashboardWidgetPolicy` defers to the dashboard through the Gate: reading a placement needs `view` on its dashboard, changing one needs `update`. `DashboardSharePolicy` defers to `share` on the dashboard. So a replacement dashboard policy governs its widgets and shares too.

### Turning authorization off

`atrium.authorization.enabled` (`ATRIUM_AUTHORIZATION_ENABLED`) is on by default, with the same meaning in every suite package (D-020). Off, every signed-in user passes Atrium's ability checks: the `atrium.view` gate and the `atrium.dashboards.manage-global` ability, so anyone who can sign in opens Atrium and manages global dashboards. Your guard still authenticates every request (a guest still gets 401), and dashboard ownership and shares still decide personal dashboards: the policies above run either way, so a user never sees or changes another's dashboard that is not shared with them. It is a security setting: leave it on in production. A published config from v2.0 with a plain `'authorization' => false` is still read.

```php
// config/atrium.php
'authorization' => [
    'enabled' => filter_var(env('ATRIUM_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
],
```

Swap a policy by pointing the model at your own class, typically one extending the bundled policy:

```php
// config/atrium.php
'policies' => [
    DashboardModel::class => App\Policies\AtriumDashboardPolicy::class,
    DashboardWidgetModel::class => DashboardWidgetPolicy::class,
    DashboardShareModel::class => DashboardSharePolicy::class,
],
```

```php
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardPolicy;
use Illuminate\Database\Eloquent\Model;

class AtriumDashboardPolicy extends DashboardPolicy
{
    // Admins may also delete the dashboards shared with them.
    public function delete(Model $user, DashboardModel $dashboard): bool
    {
        return parent::delete($user, $dashboard) || ($user->is_admin && $user->can('view', $dashboard));
    }
}
```

## Permissions

Atrium declares its abilities in Keystone's `Abilities` registry (`RefactorCircus\Atrium\Support\Authorization\AtriumAbilities`, D-019), so a role store such as Guardian lists them, seeds its default roles with them (`php artisan guardian:sync-permissions`) and grants them:

| Ability | Allows | Granted to |
| --- | --- | --- |
| `atrium.view` | Opening Atrium: its page, its API and its MCP server, with the user's own dashboards and those shared with them. | `admin`, `member` |
| `atrium.dashboards.manage-global` | Creating, editing, laying out, sharing and deleting global dashboards, and turning a dashboard global or back. | nobody by default: it changes what every user sees, so grant it on purpose (a super-admin always has it) |
| `atrium.audit.view` | Reading Atrium's whole history, which Keen serves (`GET history`, `list-atrium-history-tool`). | `admin` |
| `atrium.keen` | `audit.enabled` | on |
| `atrium.spotlight` | `spotlight.enabled` | on |

`atrium.gate` and `atrium.abilities.manage_global_dashboards` default to the first two, so an app can still point either key at an ability of its own; `atrium.audit.view` has no config key. Each is asked of the Gate when the app defines it there, otherwise of Keystone's bound `Permissions` (the role store, or, without one, the Gate and its `Gate::before` hooks). Without a role store, define them on the Gate (`Gate::define('atrium.view', ...)`). The v2.0 gates, `viewAtrium` and `manageAtriumGlobalDashboards`, still grant them while an app defines them.

### Who reads the history

Keen serves Atrium's history (see [Atrium's history, served by Keen](#atriums-history-served-by-keen)) and asks Atrium's own rule, which `AtriumServiceProvider::boot()` gives it with `Keen::authorizeHistory('atrium', …)` (`RefactorCircus\Atrium\Support\Authorization\AtriumHistory`):

- a guest is refused;
- the whole history needs `atrium.audit.view`, asked like Atrium's other abilities: of Keystone's bound `Permissions`, then of the Gate when the app defines it there. While `atrium.authorization.enabled` is off, every signed-in user has it;
- one dashboard's history needs that dashboard's `view` policy, so its owner and the audiences it is shared with read it, and a deleted dashboard's history needs `viewAny` on its class.

With Guardian, `php artisan guardian:sync-permissions` seeds `atrium.audit.view` into `admin`; grant it to any other role that should read the history. Without a role store, define it: `Gate::define('atrium.audit.view', fn ($user) => $user->is_admin)`. The history shows who changed which dashboard, so grant it only to people who may see that.

Personal dashboards need no ability beyond `atrium.view`: ownership and shares decide them, as [Authorization](#authorization) describes. Settings panels, widgets, nav items, search sources and screen extensions are authorized by whoever declares them (their `authorize()` callbacks, `can()` and `permission()`), so Atrium adds no ability for them.

## Extending Atrium's own behavior

Atrium's writes follow the same pattern its plugins should. Requests own validation and authorization and expose their work through `persist()`; controllers only pass through. The work itself lives in an action, which announces that it is starting, wraps the write in a transaction, and announces that it finished once the write commits.

```php
$dashboard = app(CreateDashboardAction::class)->execute(new CreateDashboardData('Operations'), $user);
```

Actions expose `execute()` and keep `handle()` protected, so there is one entry point per action. Their input is a `final readonly` Data object (`CreateDashboardData`, `UpdateDashboardData`, `SaveDashboardLayoutData`, whose `widgets` are `WidgetPlacementData`, `ShareDashboardData`, `UpdateDashboardShareData` and `CloneDashboardData`, in `RefactorCircus\Atrium\Domains\Dashboard\Data`, on refactor-circus/keystone's `Data`), never an array: build it with `new` for values your code vouches for, or with `CreateDashboardData::from($input)` to validate untrusted input against its `rules()`. Code that vouches for the dashboard's state may leave out `version`; the save is then not checked against it.

## Package layout

The code is organised into domain modules under `src/Domains/{Domain}`, namespace `RefactorCircus\Atrium\Domains\{Domain}`. Each has its own service provider, registered by `RefactorCircus\Atrium\Domains\DomainServiceProvider`, which `AtriumServiceProvider` registers in turn. Each domain loads its own `routes.php` into the one API group; the `Frontend` domain registers the page and asset routes outside it, and the `Mcp` domain the MCP server's.

| Domain | What lives there |
| --- | --- |
| `Access` | `Services\Gatekeeper`, the `Concerns\Gated` trait, and the `Authorize`, `ForceJsonResponse` and `EnsureFeaturesAreEnabled` middleware (`Http\Middleware`) |
| `Frontend` | The page and its files: `Services\AppPage` (the `atrium::app` view's data: Nuxt's runtime config, the import map, stylesheets, boot data and scripts), `Services\ModuleDiscovery` (modules from `extra.atrium`, cached by `atrium:discover`), `Services\ModuleRegistry` (`Atrium::module()`, `Atrium::script()`, `Atrium::style()`), `Services\FrontendBuild`, `Services\FrontendAssets` (the `atrium.assets` route's allow-list), `Data\ModuleManifest` and `Http\Controllers\FrontendController`. The one place in `src/` that renders HTML |
| `Dashboard` | `Models\DashboardModel`, `Models\DashboardWidgetModel` and `Models\DashboardShareModel`, their resources (`Resources\DashboardResource`, `Resources\DashboardWidgetResource`, `Resources\DashboardShareResource`), policies, actions, events, requests and controllers, `Enums\SharePermission`, `Support\UserAudienceResolver`, `Services\Audiences` (the current user's audiences, scoped) and `Services\DashboardManager` |
| `Integrations` | The integration framework: `Services\IntegrationManifests` (reads and checks manifests: `Support\ManifestSchema`, `Support\ManifestValues`), `Services\IntegrationRegistry`, `Services\IntegrationHooks`, the `Contracts\InstalledPackages` seam (the installed packages' manifests), `Services\IntegrationFeatures` (Pennant or all-on), `Data\ScreenDeclaration` and the `atrium.screens.show` endpoint. No package's declarations: each ships its manifest |
| `Mcp` | The MCP server: `AtriumServer` (its `TOOLS`), `McpServiceProvider` (the `atrium.mcp` route and the OAuth routes, unless `atrium.mcp.web.enabled` is off, and the local `atrium` server while `atrium.mcp.local.enabled` is on) and one `Tools\{Route}Tool` per API route on the `Tools\AtriumTool` base (the gate, the uuid lookup, validation and the error codes). It imports the other domains' actions, Data and resources, as their HTTP layer does; no domain imports it |
| `Navigation` | `Data\NavItem`, `Data\NavGroup`, `Services\NavigationRegistry` and the shell endpoint (`Http\Resources\ShellResource`) |
| `Plugins` | The `Contracts\Plugin` contract, the `Support\Plugin` base class, `Services\PluginRegistry`, Composer discovery, plugin routes and the plugin commands |
| `Screens` | `Data\Screen`, `Data\TabDefinition`, `Data\SectionDefinition` and `Data\ResolvedScreen`, `Services\ScreenExtensions` (the registry behind `Atrium::screens()`), `Services\ScreenVisibility` and `Http\Resources\ResolvedScreenResource` |
| `Search` | `Data\SearchSource`, `Data\SearchResult`, `Services\SearchRegistry` and the search endpoint |
| `Settings` | `Data\SettingsPanel`, `Services\SettingsRegistry` and the settings endpoints |
| `Themes` | `Data\Theme`, `Services\ThemeRegistry` and `Features\ThemeSwitcherFeature` |
| `Widgets` | `Data\WidgetDefinition`, `Services\WidgetRegistry` and the widget catalogue endpoint |

Package-wide pieces stay at the top level: the `Atrium` class and facade, the `Http\Requests\Request` base class, `Contracts` (`ResolvesAudiences`), `Exceptions` (`AtriumException`, `UnserializableDataException`), `Support` (`ClientPath`, `Iconify`, `JsonData`, `Tables`, `ScreenAccess`, `ServiceProvider`) and `Testing` (`ResetsScreenExtensions`, `Parity`). The `Action` base, the event contracts and the `DispatchesModelEvents` trait come from [refactor-circus/keystone](https://github.com/Refactor-Circus/Keystone), the shared runtime of the suite.

The models keep the class names they had before the domain move (`RefactorCircus\Atrium\Models\Dashboard`, `RefactorCircus\Atrium\Models\DashboardWidget`) as their morph aliases, so any polymorphic column or audit record that stored those names still resolves, and new records store the same values. `DashboardShareModel`'s alias is `atrium.dashboard_share`.

The front end lives in `ui/`, a pnpm workspace (Node and pnpm pinned in `.nvmrc` and `ui/package.json`, `ui/pnpm-lock.yaml` committed):

| Folder | What lives there |
| --- | --- |
| `ui/sdk` | `@refactor-circus/atrium`, the SDK: the registry, the `useAtrium*` composables, the `Atrium*` components, the stores, the types (`src/types/atrium.ts`, aliases of the generated `src/client/schema.d.ts`), `defineAtriumModule()`, the Vite preset (`vite/`, with Nuxt UI's theme config in `vite/ui-config.mjs`), the theme tokens (`css/theme.css`), Atrium's strings (`locales/en.json`), the test helpers (`src/testing`) and the contract fixtures (`test/fixtures`) |
| `ui/app` | Atrium's own Nuxt 4 app (`nuxt.config.ts`): its client plugin (`app/plugins/atrium.client.ts`, which installs the modules), layouts, core pages and stylesheet (`app/assets/atrium.css`), and the eight shared entries (`src/shared/*.ts`), built to the committed `dist/` with `dist/build.json` |
| `ui/workbench` | The workbench's own module: the demo plugin's widgets and extensions |
| `ui/scripts` | `dist.mjs` (the build into `dist/`, and `--check`: a fresh build must match `dist/` byte for byte, the hashes in `build.json` must match, and the entry script must stay within 1.5x the v2.0.0 entry's gzip size), `generate-client.mjs`, `nuxt-ui-theme.mjs` (Nuxt UI's theme for module styles) and `check-consumer.mjs` (a module built, type-checked and tested against the packed SDK) |

## Configuration

| Key | Purpose |
| --- | --- |
| `routes.enabled` | Whether Atrium registers its API routes at all. On by default (`ATRIUM_ROUTES_ENABLED`). |
| `routes.prefix` | The URI prefix of every route. Defaults to `atrium/api`. |
| `routes.middleware` | The middleware of every API route, plugin routes and Keen's history route included. Defaults to `['api', 'auth:api', Authorize::class]`: the `api` group, Passport's guard, then the gate. Swap the guard (`auth:sanctum`) for another client. `Authorize` stays last. It must be a list of strings: anything else (a single string, a keyed array, a closure in the list) falls back to `['api', 'auth:api']`, without `Authorize`. |
| `client_path` | Where the page is served and the base of every front-end path. Defaults to `/atrium`. |
| `client.enabled` | Whether Atrium serves the page and its files. Turn it off for a front end of your own that talks to the API. |
| `client.middleware` | The page's middleware. Defaults to `['web', 'auth', Authorize::class]`; Passport's `CreateFreshApiToken` always runs after it. |
| `mcp.web.enabled` | Whether Atrium serves its MCP server over HTTP, with laravel/mcp's OAuth routes. On by default (`ATRIUM_MCP_WEB_ENABLED`, read as a boolean). See [MCP server](#mcp-server). |
| `mcp.web.route` | The MCP server's path, the route `atrium.mcp`. Defaults to `mcp/atrium`. |
| `mcp.web.middleware` | The MCP server's middleware. Defaults to `['api', 'auth:api', Authorize::class]`. |
| `mcp.local.enabled` | Whether `php artisan mcp:start atrium` serves the server over stdio. On only while `APP_ENV` is `local` (`ATRIUM_MCP_LOCAL_ENABLED`). |
| `mcp.local.handle` | The local server's handle. Defaults to `atrium`. |
| `authorization.enabled` | Whether Atrium checks its abilities (`gate`, `abilities`). On by default (`ATRIUM_AUTHORIZATION_ENABLED`); off, every signed-in user passes them, while ownership and shares still decide dashboards. See [Turning authorization off](#turning-authorization-off). |
| `abilities.manage_global_dashboards` | The ability that manages global dashboards. Defaults to `atrium.dashboards.manage-global` (its name before D-019, the `manageAtriumGlobalDashboards` gate, still grants it); granted nowhere, it denies. |
| `audiences.types` | The audience aliases a share may name, each mapped to its model. Defaults to `['user' => null]` (your auth provider's model). |
| `audiences.resolver` | The `ResolvesAudiences` class giving a user's audiences. Defaults to `UserAudienceResolver` (the user alone). |
| `assets.path` | The prefix of the route the page's files are served from (`/vendor/atrium/{owner}/{version}/{path}`). Defaults to `vendor/atrium`. |
| `scripts` | The application's own scripts, loaded after every module's: URLs, or entries of the app's Vite build. `Atrium::script()` adds more. |
| `styles` | The application's own stylesheets, loaded after every module's. `Atrium::style()` adds more. |
| `icons.remote` | Whether icons outside the bundled collections (Lucide) load from the Iconify API. Defaults to `false`: no request leaves the page. |
| `gate` | The ability `Authorize` checks. Defaults to `atrium.view` (D-019); the v2.0 `viewAtrium` gate still lets a user in while defined. |
| `policies` | The policy class the Gate uses for `DashboardModel`, `DashboardWidgetModel` and `DashboardShareModel`. |
| `tables` | The table each model is stored in (`dashboards`, `dashboard_widgets`, `dashboard_shares`). Rename them **before** migrating: the migrations and models read the same keys, and a published config that lists only some keeps the defaults for the rest. |
| `audit.enabled` | Whether Keen records Atrium's own dashboard changes and serves Atrium's history (`GET history`, `list-atrium-history-tool`). On by default (`ATRIUM_AUDIT_ENABLED`); off, the route answers 404 and the tool is not listed. |
| `keen.history.routes` | Whether Atrium registers Keen's `GET history` in its API group. On by default (`ATRIUM_KEEN_HISTORY_ROUTES`, read as a boolean); re-run `route:cache` after changing it. |
| `keen.history.mcp` | Whether Atrium's MCP server offers `list-atrium-history-tool`. On by default (`ATRIUM_KEEN_HISTORY_MCP`, read as a boolean). |
| `cortex.enabled` | Whether Cortex 3, when installed, offers Atrium's MCP server (its dashboard-writing tools included) to its agents. On by default (`ATRIUM_CORTEX_ENABLED`, read as a boolean). See [Cortex agents](#cortex-agents). |
| `discover` | Whether to discover plugins and front-end modules from installed packages. |
| `plugins` | Plugin classes registered manually. |
| `disabled` | Plugin and module keys to hide. |
| `themes` | `default`, `switcher_feature` and your own themes under `available`. |
| `theme` | Token values for the built-in `atrium` theme. |
| `search.concurrency` | The `Concurrency` driver search sources run with: `sync` (default), `process` or `fork`. Null uses the application's default. |
| `search.concurrency_limit` | The most search sources run at once when classification is not choosing them. Null for no limit. |
| `search.timeout` | Seconds a search source may run before it is stopped. Enforced by the `process` driver. |
| `search.min_length` | The fewest characters a query needs (2); a shorter one gets 422. |
| `search.results` | `per_source` and `total` result caps. Null for no limit. |
| `search.classification` | `enabled`, `sources` (how many of the most likely sources run, default 3), `provider`, and `model` for classifying search queries with laravel/ai. |
| `integrations` | One entry per suite package (`cortex`, `impex`, `keen`, `pennantplus`, `polycart`, `roster`, `showroom`): `enabled`, `api_base`, `features`, and the cross-package hook settings. See [Suite integrations](#suite-integrations). |

At boot, Atrium logs one warning per process if the v1 keys `path`, `domain`, `middleware`, `alpine` or `logout_route` are still in `config/atrium.php`.

## Commands

| Command | Purpose |
| --- | --- |
| `atrium:install` | Publish the config, and print the gate stub. |
| `atrium:plugins` | List the plugins currently registered. |
| `atrium:discover` | Cache the plugins and front-end modules installed packages declare (also run by `package:discover` and `optimize`). |
| `atrium:clear-discovered` | Remove both caches (also run by `optimize:clear`). |
| `atrium:plugin` | Generate a new plugin class. |

## Failed actions and analytics

Every action that fires an event when it starts and when it finishes also fires one when it fails: `...FailedActionEvent`, named after the starting event. It carries the exception first, then what the starting event carried, and the exception still reaches the caller. Failed events fire at once, not after a commit, since the action's own work was rolled back.

```php
use RefactorCircus\Atrium\Domains\Dashboard\Events\DashboardCreatingFailedActionEvent;

Event::listen(function (DashboardCreatingFailedActionEvent $event): void {
    report_to_ops($event->exception);
});
```

An exception often cannot be serialized, so in a queued listener copy what you need from it first. Listen for every failure in the suite with `RefactorCircus\Keystone\Contracts\ActionFailedEvent`.

With `keen.failures` on, [Keen](https://github.com/Refactor-Circus/Keen) records failed actions in the audit log too, without the message or the input.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `atrium.spotlight.events` are tracked for signed-in users. Set `ATRIUM_SPOTLIGHT_ENABLED=false`, or turn off the `atrium.spotlight` flag, to stop. Atrium does not require Spotlight.

## Testing

```bash
composer test      # PHPStan, Pint, type coverage and Pest
composer test:ui   # the front end: frozen pnpm install, the generated-client and theme checks, typecheck, Vitest (the browser tests too), the consumer build, the dist check and every build
```

`composer test` needs no Node: `tests/Feature/Frontend/BuildFreshnessTest.php` recomputes the source hash of every committed build (`dist/` and the workbench module's `dist/atrium/`, D-085) in PHP and fails when a build is stale. `composer test:ui` needs the Node and pnpm versions pinned in `.nvmrc` and `ui/package.json`, and rebuilds everything. Its browser tests (Vitest driving Chromium through Playwright, `ui/app/test/browser`) load fixture modules built against the SDK into the Nuxt build, as the page does: they check that a module shares the app's `vue`, router and Pinia store, that a module built for shared API `1.x` is refused while the others load, and the boot order. The dist check rebuilds into a temporary folder and fails on any difference from the committed `dist/`, on a `build.json` hash that does not match, and when the entry script's gzip size passes 1.5x the v2.0.0 entry's; CI requires it. The workspace's own scripts:

```bash
pnpm -C ui install
pnpm -C ui build             # Atrium's Nuxt app into dist/, then the workbench's module
pnpm -C ui test              # Vitest, every package of the workspace, then the dist check
pnpm -C ui dist:check        # a fresh build matches dist/, the hashes and the size budget
pnpm -C ui typecheck
pnpm -C ui dev               # rebuild the workbench's module on change; rebuild the app with pnpm -C ui build
pnpm -C ui generate:client   # regenerate ui/sdk/src/client/schema.d.ts from openapi.json
pnpm -C ui theme:check       # Nuxt UI's theme for module styles is current
```

The PHP suite writes the API's contract fixtures (`ui/sdk/test/fixtures/*.json`) only on request, with `UPDATE_FIXTURES=1 vendor/bin/pest`; a plain run compares them and fails on a difference, and Vitest checks each fixture against the SDK's TypeScript types.

To see a working dashboard locally:

```bash
composer serve   # the page on http://127.0.0.1:8000/atrium
```

The workbench signs you in through `/_workbench` as `admin@example.com` (Atrium's `auth` middleware sends a guest there as the login route), so the page runs on the session and its API on the Passport cookie, as a host's would; it makes Passport's keys on its first boot. Every `composer serve` reseeds the workbench with a demo shop through Atrium's own actions: a few users, the signed-in admin's default and second dashboards with widgets placed, and a global dashboard. Its demo plugin exercises every plugin surface, including permission- and feature-gated navigation, a lazy widget, a settings panel with screen extensions, and two search sources, rendered by the workbench's module (`ui/workbench`). `workbench/app/Atrium/DemoSuite.php` reports every suite package installed, with the suite's integration manifests from `tests/Fixtures/Manifests/{pkg}/integration.json` (a checkout's own `dist/atrium/integration.json` wins once it ships one), and points the integrations at `workbench/app/Atrium/SuiteStandIn.php`, which answers each package's API at `/_suite/{pkg}`. Atrium's front end depends on none of the packages' modules, so by default the workbench shows Atrium's core, its own module and the integrations' fallback cards. To see the packages' modules, point `ATRIUM_SUITE_PATH` at a folder of sibling checkouts (`Cortex`, `Guardian`, … each with its built `dist/atrium/`): the workbench loads each one's module from its `composer.json` `extra.atrium`, as discovery would an installed package's, and the stand-in answers from each one's `openapi.json`:

```bash
ATRIUM_SUITE_PATH=/path/to/checkouts composer serve
```

Run `pnpm -C ui dev` beside it to rebuild on change.

## Credits

- [Refactor Circus](https://github.com/Refactor-Circus)

The front end is built on [Nuxt](https://nuxt.com) and [Nuxt UI](https://ui.nuxt.com) (both MIT), Nuxt UI as a Nuxt module.

## License

The MIT License (MIT). See [License File](LICENSE.md) for more information.
