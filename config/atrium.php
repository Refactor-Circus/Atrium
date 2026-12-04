<?php

declare(strict_types=1);
use RefactorCircus\Atrium\Domains\Access\Http\Middleware\Authorize;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardShareModel;
use RefactorCircus\Atrium\Domains\Dashboard\Models\DashboardWidgetModel;
use RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardPolicy;
use RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardSharePolicy;
use RefactorCircus\Atrium\Domains\Dashboard\Policies\DashboardWidgetPolicy;
use RefactorCircus\Atrium\Domains\Dashboard\Support\UserAudienceResolver;
use RefactorCircus\Atrium\Domains\Themes\Features\ThemeSwitcherFeature;

return [

    /*
    |--------------------------------------------------------------------------
    | API Routes
    |--------------------------------------------------------------------------
    |
    | Atrium serves its dashboard as a JSON API, which its front end (the page
    | below) renders. Every route, plugin routes included, is registered
    | under this prefix and middleware and named `atrium.*`.
    |
    | enabled:     Set to false to register no API route at all.
    | prefix:      The URI prefix of every route. Default: `atrium/api`.
    | middleware:  The middleware of every route. Default:
    |              ['api', 'auth:api', Authorize::class]: the `api` group
    |              (route model binding), Passport's guard, then the gate.
    |
    | The API signs users in through Laravel Passport (`auth:api`): run
    | `php artisan passport:install`, give your `api` guard the
    | `passport` driver and your user model Passport's HasApiTokens.
    | Atrium's page runs Passport's CreateFreshApiToken, so its front end
    | calls the API with the `laravel_token` cookie the page set and the
    | page's CSRF token, with no setup of its own.
    |
    | Keep Authorize::class last: it checks the `atrium.view` ability below
    | against the user the guard signed in, so it must run after the guard.
    | Errors are always JSON: a guest gets 401, never a redirect to a login
    | page.
    |
    | Another client of the API (a script, an app on another origin) sends a
    | Passport access token in the `Authorization` header. To use another
    | guard, swap `auth:api` for it, e.g. `auth:sanctum` for Sanctum:
    | ['api', 'auth:sanctum', Authorize::class]. Across origins it needs the
    | host's own setup: CORS `paths` with the prefix, and for cookies
    | `supports_credentials` and the Sanctum SPA flow (CSRF cookie first);
    | for tokens, the `Authorization` header.
    |
    */

    'routes' => [
        'enabled' => true,

        'prefix' => 'atrium/api',

        'middleware' => [
            'api',
            'auth:api',
            Authorize::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | The Page
    |--------------------------------------------------------------------------
    |
    | Atrium ships its front end prebuilt and serves it itself: one Blade page
    | for every path under `client_path`, so a host needs no Node and no
    | build step (D-079). Each installed package's front-end module, and the
    | app's own scripts, load into that page (D-082).
    |
    | client_path:        Where the page is served, and the base of every
    |                     path the front end routes to. Default: `/atrium`.
    |                     Links on this app's host under it are sent
    |                     relative to it; any other link as external.
    | client.enabled:     Set to false to serve neither the page nor its
    |                     assets (a host that serves its own front end).
    | client.middleware:  The page's middleware: your session and guard, then
    |                     Authorize. A guest is sent to your login page.
    |                     Passport's CreateFreshApiToken always runs after
    |                     them, setting the cookie the front end calls the
    |                     API with: keep your session (`web`) in the list.
    | assets.path:        Where the prebuilt files are served from, Atrium's
    |                     and each module's: `/vendor/atrium/{owner}/{version}/…`,
    |                     straight from the packages, cached for a year. No
    |                     publish step; nothing is written to public/.
    | scripts, styles:    The app's own scripts and stylesheets, loaded after
    |                     every module's: URLs, or entries of the app's Vite
    |                     build (`resources/js/atrium.ts`). Atrium::script()
    |                     and Atrium::style() add more from a provider.
    | icons.remote:       Fetch icons outside the bundled collections (Lucide)
    |                     from the Iconify API. Off: no request leaves the page.
    |
    */

    'client_path' => '/atrium',

    'client' => [
        'enabled' => true,

        'middleware' => [
            'web',
            'auth',
            Authorize::class,
        ],
    ],

    'assets' => [
        'path' => 'vendor/atrium',
    ],

    'scripts' => [
        //
    ],

    'styles' => [
        //
    ],

    'icons' => [
        'remote' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP Server
    |--------------------------------------------------------------------------
    |
    | Atrium serves an MCP server (laravel/mcp) with one tool per `atrium.*`
    | API route, so an AI client can do what the front end does: list,
    | create, share, clone and lay out dashboards, search, and so on. Each
    | tool runs the same action, validation and authorization as its route.
    |
    | enabled:     Set to true to serve the server. Default false (opt-in),
    |              from ATRIUM_MCP_ENABLED and read as a boolean, so "false"
    |              or "off" from an env file keeps it off. While it is off
    |              neither the server's route nor the OAuth routes exist.
    | path:        The URI of the server's route, named `atrium.mcp`.
    |              Default: `mcp/atrium`.
    | middleware:  The server's middleware. Default:
    |              ['auth:api', Authorize::class]: Passport's guard, then
    |              the `atrium.view` ability below.
    |
    | The server authenticates with OAuth through Laravel Passport: while it
    | is on, Atrium registers laravel/mcp's OAuth discovery and client
    | registration routes (Mcp::oauthRoutes()), so an MCP client can sign
    | a user in. Run `php artisan passport:install` and give your `api`
    | guard the `passport` driver. Never drop the guard from `middleware`:
    | without it every tool answers to anyone who can reach the path. Keep
    | Authorize::class last: it checks the gate against the user the guard
    | signed in, so it must run after the guard.
    |
    */

    'mcp' => [
        'enabled' => filter_var(env('ATRIUM_MCP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

        'path' => 'mcp/atrium',

        'middleware' => [
            'auth:api',
            Authorize::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization Gate
    |--------------------------------------------------------------------------
    |
    | The ability Authorize checks on the page, every API route and the MCP
    | server: `atrium.view` (D-019). A role store such as Guardian grants it
    | (to its `admin` and `member` roles once `guardian:sync-permissions`
    | has run); without one, define it with Gate::define('atrium.view', ...)
    | in a service provider. The v2.0 `viewAtrium` gate still lets a user in
    | while the app defines it. While neither is defined and no role store is
    | installed, a user model implementing
    | RefactorCircus\Atrium\Domains\Access\Contracts\AtriumUser decides with
    | canAccessAtrium(); any other signed-in user gets in only in the
    | `local` environment (D-086). Never run a shared server with
    | APP_ENV=local unless every user who can sign in may see the dashboard.
    |
    */

    'gate' => 'atrium.view',

    /*
    |--------------------------------------------------------------------------
    | Policies
    |--------------------------------------------------------------------------
    |
    | The policy the Gate uses for each model. Every dashboard request is
    | checked against these, on top of the gate above. By default a
    | dashboard's owner may do anything, the audiences it is shared with may
    | view it (or edit it, with an `edit` share), everyone may view a global
    | dashboard, widget placements follow their dashboard, and its shares
    | are managed by whoever may share it. Point a model at your own class
    | to replace its policy.
    |
    */

    'policies' => [
        DashboardModel::class => DashboardPolicy::class,
        DashboardWidgetModel::class => DashboardWidgetPolicy::class,
        DashboardShareModel::class => DashboardSharePolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Abilities
    |--------------------------------------------------------------------------
    |
    | The abilities the dashboard policy checks on top of ownership and
    | shares (D-019). Each is asked of the role store (Guardian grants it
    | to the roles you choose) and of the Gate: without a role store, define
    | it in a service provider with Gate::define().
    |
    | manage_global_dashboards: The ability needed to create, update, delete,
    |              lay out or toggle a global dashboard (one shown to every
    |              user, with no owner). Default:
    |              `atrium.dashboards.manage-global`. Its earlier name, the
    |              `manageAtriumGlobalDashboards` gate, still grants it while
    |              the app defines it. Until something grants it, every such
    |              request is denied: no one manages global dashboards until
    |              you say who may. Grant it only to people you trust to
    |              change what every user sees.
    |
    */

    'abilities' => [
        'manage_global_dashboards' => 'atrium.dashboards.manage-global',
    ],

    /*
    |--------------------------------------------------------------------------
    | Share Audiences
    |--------------------------------------------------------------------------
    |
    | Who a dashboard can be shared with. A share names an audience by its
    | alias and key (a user, a team, a role) and gives it `view` or `edit`.
    | Atrium checks a share against the audiences of the signed-in user, once
    | per request.
    |
    | types:       The audience aliases a share may name, each mapped to its
    |              Eloquent model class. Default: the `user` alias alone. A
    |              null model is the model of your default guard's
    |              auth provider (App\Models\User in a new app); a provider
    |              that is not Eloquent, or has no model, throws a clear error.
    |              Add aliases for your own groups, e.g. 'team' => Team::class.
    | resolver:    The class that returns a user's audiences, as
    |              [alias => list of keys]. It implements
    |              RefactorCircus\Atrium\Contracts\ResolvesAudiences. The
    |              default UserAudienceResolver returns the user alone; swap
    |              in your own to apply team or role shares.
    |
    | A share reaches everyone in the audience, so the resolver decides who
    | sees a shared dashboard: return only the audiences a user truly
    | belongs to.
    |
    */

    'audiences' => [
        'types' => [
            'user' => null,
        ],

        'resolver' => UserAudienceResolver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each of Atrium's records is stored in. Set these before running
    | the migrations: the migrations and models both read them. Keys left out
    | keep their default.
    |
    */

    'tables' => [
        'dashboards' => 'atrium_dashboards',
        'dashboard_widgets' => 'atrium_dashboard_widgets',
        'dashboard_shares' => 'atrium_dashboard_shares',
    ],

    /*
    |--------------------------------------------------------------------------
    | Auditing
    |--------------------------------------------------------------------------
    |
    | Atrium keeps no audit log of its own. With refactor-circus/keen
    | installed, Keen records every dashboard change Atrium makes and shows
    | each package's history.
    |
    | enabled: Set to false to keep Atrium's own dashboard changes out of the
    |          audit log even while Keen is installed.
    |
    */

    'audit' => [
        'enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins
    |--------------------------------------------------------------------------
    |
    | Plugins are discovered automatically from installed packages that
    | declare them under "extra.atrium.plugins" in their composer.json. The
    | list is cached in bootstrap/cache/atrium-plugins.php by `atrium:discover`
    | (run by `package:discover` and `optimize`) and removed by
    | `optimize:clear`; without the cache it is read on every boot.
    |
    | Add plugin classes here to register them manually, and list plugin keys
    | under "disabled" to hide discovered plugins you do not want.
    |
    */

    'discover' => true,

    'plugins' => [
        //
    ],

    'disabled' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Global Search
    |--------------------------------------------------------------------------
    |
    | Every search source runs concurrently, and a source that throws or
    | runs out of time is reported and skipped rather than failing the
    | whole search.
    |
    | concurrency: The Concurrency driver to run sources with - `sync`,
    |              `process` or `fork`. Null uses the application's default.
    |              `sync` (the default) runs the sources one after another
    |              inside the request, which is cheapest for fast sources.
    |              `process` starts a PHP process per source on every search,
    |              which costs a framework boot each, but runs them at once
    |              and is the only driver that enforces `timeout`; opt into
    |              it for slow sources. `fork` needs spatie/fork and the
    |              console. Process and fork run each source outside the
    |              request, so Atrium hands each one the signed-in user;
    |              anything else a source needs from the request is not
    |              available to it.
    | concurrency_limit:
    |              The most sources searched at once when classification is
    |              not choosing them. The rest wait, and each starts as soon
    |              as a running one finishes. Null runs every source at once.
    | timeout:     Seconds a source may run before it is stopped and left
    |              out. A source's own `timeout()` overrides it. Only the
    |              process driver can enforce it; null means no limit.
    |
    | min_length:  The fewest characters a query needs before the search box
    |              asks for results, and before the search endpoint runs any
    |              source. Shorter queries return no results. Null for no
    |              minimum.
    |
    | results.per_source: The most results one source contributes.
    | results.total:      The most results returned for one query.
    |              Null for either means no limit.
    |
    | classification.enabled: Classify the query with laravel/ai (Jev, by
    |              default) to decide what is being searched for, and only
    |              run the most likely sources. Needs laravel/ai installed.
    | classification.sources: How many of the most likely sources to run.
    | classification.provider / classification.model:
    |              Override laravel/ai's classification provider and model.
    |
    */

    'search' => [
        'concurrency' => 'sync',

        'concurrency_limit' => null,

        'timeout' => 5,

        'min_length' => 2,

        'results' => [
            'per_source' => 5,
            'total' => 20,
        ],

        'classification' => [
            'enabled' => false,
            'sources' => 3,
            'provider' => null,
            'model' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Themes
    |--------------------------------------------------------------------------
    |
    | Atrium ships six themes - `atrium` (indigo), `harbor` (teal), `sunset`
    | (orange), `forest` (green), `midnight` (violet) and `ledger`
    | (monochrome, with navigation across the top) - and people pick one from
    | the switcher beside the light/dark toggle. Their choice is kept in their
    | browser.
    |
    | default:          The theme shown until someone picks another.
    | switcher_feature: A feature the switcher shows behind, checked through
    |                   Atrium's feature resolver. ThemeSwitcherFeature is a
    |                   Pennant feature: with refactor-circus/pennantplus it is on until
    |                   you turn it off, globally or for some users. With no
    |                   feature resolver every feature is on, so the switcher
    |                   always shows. Null always shows it too; a feature name
    |                   of your own gates it.
    | available:        Your own themes. Each key is a design token of
    |                   Atrium's stylesheet without `--color-`; set the
    |                   `-dark` tokens too so dark mode stays readable.
    |                   `layout` is `sidebar` (the default) or `top`.
    |
    | Packages register themes with Atrium::theme(Theme::make('...')).
    |
    */

    'themes' => [
        'default' => 'atrium',

        'switcher_feature' => ThemeSwitcherFeature::class,

        'available' => [
            // 'dusk' => [
            //     'label' => 'Dusk',
            //     'swatch' => '#ea580c',
            //     'radius' => '0.5rem',
            //     'layout' => 'sidebar',
            //     'colors' => ['primary' => '#ea580c', 'primary-dark' => '#fb923c'],
            // ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Theme overrides
    |--------------------------------------------------------------------------
    |
    | These values override the design tokens of the built-in `atrium` theme,
    | so it can be retuned at runtime without rebuilding any assets. Any key
    | here becomes "--color-{key}". To offer a whole new look, add a theme
    | under `themes.available` instead.
    |
    | Atrium's stylesheet (ui/app/src/assets/atrium.css) lists every token.
    |
    */

    'theme' => [
        // 'primary' => '#4f46e5',
        // 'on-primary' => '#ffffff',
    ],

    /*
    |--------------------------------------------------------------------------
    | Integrations
    |--------------------------------------------------------------------------
    |
    | Atrium hosts the front ends of packages that ship an Atrium module and
    | an integration manifest (D-090): the Refactor Circus suite (Cortex,
    | Guardian, Impex, Keen, PennantPlus, Polycart, Roster, Showroom) and any
    | other. A package declares its nav items, widgets, settings panel,
    | search sources, screens, feature flags and hooks in
    | `dist/atrium/integration.json` (composer.json `extra.atrium.integration`),
    | found by `php artisan atrium:discover`; an app adds one with
    | Atrium::module() or Atrium::integration(). Atrium's PHP never loads a
    | package's classes. Nothing needs to be listed here: each key below
    | overrides what the package's manifest says, by package key.
    |
    | enabled: an integration registers while this is true (default true, read
    | as a boolean, so "false" from an env file turns it off). Set it to false
    | to hide a package from Atrium while keeping it installed.
    |
    | api_base: where the module calls the package's API. A non-empty value
    | wins (a path such as `/cortex/api`, or an absolute URL for a package
    | served from another host). Otherwise it is `/` plus the package's own
    | {pkg}.routes.prefix, while {pkg}.routes.enabled is true. When neither
    | applies the integration does not register, and Atrium logs a warning
    | once per process naming both keys.
    |
    | Security: the package APIs answer with their own auth. Guardian, Polycart
    | and Roster ship with their API off (guardian.routes.enabled,
    | polycart.routes.enabled and roster.routes.enabled are false), so their
    | integrations stay away until you turn the API on, behind your
    | application's authentication middleware (e.g. auth:sanctum) in that
    | package's `routes.middleware`.
    |
    | features: feature flags that must all be on for the integration to show
    | to a user: its navigation, widgets, settings panel, search sources and
    | screens. By default the manifest's (`{pkg}.atrium` for the suite). With
    | Laravel Pennant installed each resolves through
    | Feature::for($user)->active($name), so you can turn an integration off
    | globally or per user; Atrium defines a name you have not defined as on.
    | Without Pennant every flag is on. An empty list always shows the
    | integration. These are separate from the plugin features gated through
    | Atrium::resolveFeaturesUsing().
    |
    | Anything else under a package's key is read by its manifest: the
    | placements of its hooks on other packages' screens and the config its
    | screens read, each with the manifest's default until you set it. The
    | suite's (see each package's README):
    |
    | cortex.redirect_domains.screens: the screens that get Cortex's redirect
    |              domains, as a `tab` or in a slot. Default
    |              ['roster.organization' => 'tab', 'roster.user' => 'aside'].
    | impex.run_link.screens: the screens whose rows link to their Impex run,
    |              by row slot. Default ['showroom.transfers' => 'row.actions'].
    | keen.history: the Keen history section on every screen matched by
    |              `screens` (['*']) and not by `exclude` (['keen.*',
    |              'atrium.*']), in `slot` ('after'); the activity tab for each
    |              `tabs` entry (['roster.organization' => ['scope' => true]]);
    |              and the History nav item (`nav.enabled`, `nav.sort` 90,
    |              `nav.exclude`, `nav.groups`).
    | showroom.transfers.flow_prefix: the Impex flows Showroom's transfers
    |              screen lists, by name prefix ('showroom:').
    | guardian.screens: Guardian's tabs and sections on Roster's screens. A
    |              plain value is a tab; a `slot => key` entry is a section.
    | guardian.scope_types: the morph type Guardian stores for each scope
    |              (['organization' => null, 'team' => null]). A null value
    |              resolves to guardian.adopt.scope_types.{key}; a value that
    |              does not resolve to a non-empty string is dropped, and the
    |              organization access tab is skipped while `organization`
    |              does not resolve.
    |
    | Guardian: its `guardian.two-factor` and `guardian.session` middleware can
    | go on Atrium's route group (`atrium.middleware`) and on the packages' API
    | groups. A user who still owes a second factor then gets Guardian's 403,
    | and Guardian's module sends them to its two-factor challenge page
    | (/guardian/two-factor/challenge) or setup page (/guardian/two-factor/setup).
    |
    | A hook target is a screen key (`roster.user`), `{package}.*` or `*`. An
    | invalid one throws in local and testing, and is reported and skipped
    | anywhere else.
    |
    */

    'integrations' => [
        // 'polycart' => [
        //     'enabled' => true,
        //     'api_base' => null,
        //     'features' => ['polycart.atrium'],
        // ],
    ],

];
