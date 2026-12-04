---
description: "Atrium's domains (Access, Dashboard, Frontend, Integrations, Mcp, Navigation, Plugins, Screens, Search, Settings, Themes, Widgets), its top-level package-wide code (no per-package code: integrations are the packages' manifests, D-090), domain providers on Atrium\\Support\\ServiceProvider loading each domain's routes.php into the one JSON API group with loadApiRoutesFrom(), the opt-in MCP server with one tool per API route, uuid route binding, resource placement, and the Dashboard morph alias."
tags: [atrium, domains, service-providers, routes, resources, api, mcp, morph-aliases]
kind: convention
---

# Atrium Domains

Complements [[domain-modules]], [[routes]] and [[resources]]: Atrium's code sits in twelve fixed domains whose providers load their routes into the one JSON API group (the `Frontend` domain's page and asset routes and the `Mcp` domain's server route sit outside it).

## Domains

- `Access`, `Dashboard`, `Frontend`, `Integrations`, `Mcp`, `Navigation`, `Plugins`, `Screens`, `Search`, `Settings`, `Themes`, `Widgets`, under `RefactorCircus\Atrium\Domains\{Domain}`.
- A new domain is added to this list and its provider to `Domains\DomainServiceProvider::$providers`.
- `Navigation` serves the shell (`atrium.shell`, `Http\Resources\ShellResource`): app, user, navigation (with each item's `live` key), themes, settings summaries, `search` (`min_length`, `per_source`, `sources`), `integrations`, `locale` and `api_version`.
- `Integrations` is the suite integration framework: the `Integration` contract and base, `IntegrationRegistry`, the `InstalledPackages` seam, `IntegrationFeatures`, `ScreenDeclaration`, and the `atrium.screens.show` endpoint (`GET screens/{screen}`) with its own `routes.php`. It is the only domain that knows the seven suite package keys; see [[integrations]].
- `Frontend` serves the front end (D-079 to D-082): the `atrium::app` page at every path under `atrium.client_path` (route `atrium.app`, behind `atrium.client.middleware`), the built files from `/{atrium.assets.path}/{owner}/{version}/{path}` (route `atrium.assets`, no middleware), module discovery from `extra.atrium` (`ModuleDiscovery`, cached by `atrium:discover`) and the app's own modules, scripts and styles (`ModuleRegistry`: `Atrium::module()`, `Atrium::script()`, `Atrium::style()`). It is the one domain that renders HTML, and `atrium.client.enabled = false` registers neither route.
- `Screens` holds the screen extensions registry: `Data\Screen`, `Data\TabDefinition`, `Data\SectionDefinition` and `Data\ResolvedScreen`, the `Services\ScreenExtensions` singleton (`Atrium::screens()`), the `scoped()` `Services\ScreenVisibility` and `Http\Resources\ResolvedScreenResource`. It registers no routes; screens are sent by the endpoints that declare them (Settings declares `atrium.settings` and `atrium.settings-panel`).
- `Mcp` serves Atrium's MCP server (laravel/mcp): `AtriumServer` (on Keystone's `Mcp\Server`, its tools behind tool search, listed in `AtriumServer::TOOLS`), one tool per `atrium.*` API route in `Tools/` (`{Route}Tool` on the abstract `Tools\AtriumTool`, named after the route with dots as dashes: `atrium-dashboards-show`), and `McpServiceProvider`. The server is opt-in: only when `atrium.mcp.enabled` is exactly `true` does the provider register the `Mcp::web()` route `atrium.mcp` at `atrium.mcp.path` (default `mcp/atrium`) behind `atrium.mcp.middleware` (default `['auth:api', Authorize::class]`), and laravel/mcp's Passport OAuth routes (`Mcp::oauthRoutes()`, D-008); otherwise neither.
  - A tool holds no behaviour of its own: it runs the `viewAtrium` gate, finds dashboards and shares by uuid through `DashboardManager` (`findVisible()`, `findShareOrFail()`), asks the same policies, builds the same Data (`XData::from()` on its arguments) and calls the same action or service as its route's request, then answers with the route's payload (`Response::structured`). Errors map to `forbidden`, `not_found`, `validation` (keyed by field) or `conflict` in `AtriumTool` (D-011).
  - A new API route needs its tool: `Testing\Parity::check()` reports routes with no tool and stray tools (excluding `atrium.app`, `atrium.assets`, `atrium.mcp` and the plugins' `atrium.plugins.*` routes), and `tests/Feature/Mcp/ParityTest.php` fails on either.
- Atrium has no History domain and no audit concept: the history screen, its components and its nav item belong to refactor-circus/keen.

## Top level

- There is no `src/Integrations/`: each package declares its integration in its own JSON manifest (`integration.json`, D-090), which the `Integrations` domain reads. Never add a package's declarations, feature class or labels to Atrium.
- Package-wide code: `Atrium` (with `API_VERSION`), `AtriumServiceProvider`, `Facades\Atrium`, `Http\Requests\Request`, `Console\Commands\InstallCommand` (`atrium:install`), `Exceptions\AtriumException` (the abstract base of every Atrium exception, on Keystone's `PackageException`), `Exceptions\UnserializableDataException`, `Contracts\ResolvesAudiences` (the host's seam for who a user is to dashboard shares, bound through `atrium.audiences.resolver`), `Testing\` (`Parity`, which checks every `atrium.*` API route has its MCP tool, and `ResetsScreenExtensions`), and `Support\` (`ClientPath`, `Iconify`, `JsonData`, `Tables`, `ScreenAccess`, `ServiceProvider`). `JsonData` and `UnserializableDataException` are top level because Widgets, Screens and Settings all use them; `ResolvesAudiences` and the `Testing\` helpers are public API for hosts and their tests.
- A domain's own exceptions sit in its `Exceptions/` (`Search\Exceptions\SearchSourceFailedException`), and its own console commands in its `Console/` (`Search\Console\InvokeSearchSourceCommand`, the hidden `atrium:search-source`), registered by its provider.
- Value objects in a domain's `Data/` include `NavItem`, `WidgetDefinition`, `SettingsPanel`, `SearchResult` and `Theme`. Their `icon()` setters take Iconify names only, and their `component` defaults to their key.

## Domain providers and routes

- Domain providers extend `RefactorCircus\Atrium\Support\ServiceProvider` (on Keystone's `Support\ServiceProvider`), not Keystone's base directly.
- Atrium's routes are a JSON API. Each domain that serves endpoints loads its own `routes.php` with `loadApiRoutesFrom()` (`$this->loadApiRoutesFrom(__DIR__.'/routes.php')`): Keystone's group from `atrium.routes.enabled`, `atrium.routes.prefix` (default `atrium/api`) and `atrium.routes.middleware` (default `['api', 'auth:api', Authorize::class]`: the `api` group's implicit binding, Passport's guard, then the `viewAtrium` gate; D-015), named `atrium.`, skipped when routes are cached or disabled. Atrium's override forces JSON rendering ahead of the configured middleware. There is no `api.php` and no package-wide routes file.
- `Authorize` stays last in `atrium.routes.middleware`, after the host's guard; it answers 401 JSON for a guest itself and 403 when the `viewAtrium` gate refuses, and runs before route model binding.
- Plugin routes are loaded by `Plugins` inside the same group once every provider has booted, under `plugins/{key}`, named `atrium.plugins.{key}.`, behind the plugin's feature middleware.
- Models bind by public identity, their `uuid` (D-006, a recorded departure from [[stored-identifiers]]' slug preference): `{dashboard:uuid}`, found among the dashboards the user may view so one they cannot see answers 404; placements by `{widget:uuid}` and shares by `{share:uuid}`, each with `scopeBindings()` so one of another dashboard is not found.
- The Dashboard routes: `dashboard` (`atrium.dashboards.default`), `dashboards` (index, store), `dashboards/{dashboard:uuid}` (show, update, destroy), `dashboards/{dashboard:uuid}/layout`, `dashboards/{dashboard:uuid}/widgets/{widget:uuid}`, `dashboards/{dashboard:uuid}/clone` (`atrium.dashboards.clone`, POST) and the share routes `dashboards/{dashboard:uuid}/shares` (`atrium.dashboards.shares.index`, `.store`) and `dashboards/{dashboard:uuid}/shares/{share:uuid}` (`.update` by PATCH, `.destroy`).
- Every endpoint is a one-line controller method, `return $request->persist();`, with a `{Verb}{Entity}Request` doing the work.

## Resources

- A model's resource sits beside it in the domain's `Resources/` (`Dashboard\Resources\DashboardResource`, `DashboardWidgetResource`).
- A payload with no model behind it sits in the domain's `Http/Resources/` (`ShellResource`, `WidgetDefinitionResource`, `ResolvedScreenResource`, `SettingsPanelResource`, `SearchResultResource`).
- Every resource is `final` and extends Keystone's `JsonResource`. Abilities go in `meta.abilities`, added by the request or manager with `->additional()`, never read from the request inside the resource. Internal ids are never exposed.

## Morph aliases

- `DashboardServiceProvider` registers one morph alias, `atrium.dashboard_share` (`DashboardShareModel::MORPH_ALIAS`), for `DashboardShareModel`. `DashboardModel` and `DashboardWidgetModel` are stored under their own class names; the v1 aliases (`RefactorCircus\Atrium\Models\Dashboard`, `...\DashboardWidget`) are gone, and a test proves they no longer resolve.
