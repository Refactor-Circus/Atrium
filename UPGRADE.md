# Upgrade guide

## Upgrading to 4.0 from 3.x

Atrium 4 requires `refactor-circus/keystone` `^4.0` and `refactor-circus/keen` `^4.0`. Composer installs it only once every suite package you use has its Keystone 4 and Keen 4 release, so upgrade them together. Keystone 4 lets no package add tools to another package's MCP server; Atrium's own MCP tools are unchanged. Then follow "Upgrading to Keen 4" below.

## Upgrading to Keen 4

Atrium requires `refactor-circus/keen` `^4.0`. Keen 4 stops adding a history route and MCP tool to every package; Atrium opts in to its own:

- `GET {atrium.routes.prefix}/history` (`atrium.history.index`) is registered while `atrium.keen.history.routes` is `true` (`ATRIUM_KEEN_HISTORY_ROUTES`).
- `list-atrium-history-tool` is on Atrium's MCP server while `atrium.keen.history.mcp` is `true` (`ATRIUM_KEEN_HISTORY_MCP`).

Both default to `true`. If you published `config/atrium.php`, add the section, or the route and tool are gone:

```php
'keen' => [
    'history' => [
        'routes' => filter_var(env('ATRIUM_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
        'mcp' => filter_var(env('ATRIUM_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
    ],
],
```

Keen reads them strictly: only the boolean `true` serves. Remove `routes`, `mcp` and `except` from the `history` section of a published `config/keen.php` (Keen 4 dropped them); `keen.history.enabled` still turns history off for every package. Re-run `php artisan route:cache` after upgrading and after changing the flags. Keen 4 also refuses history to guests everywhere; Atrium's rule (`atrium.audit.view`) is unchanged.

## Upgrading to 3.2 from 3.1

### Atrium's migrations are published, not loaded

Atrium no longer loads its migrations from the package: `php artisan migrate` runs them only once they are in your `database/migrations`, like every Refactor Circus package.

**If you already ran them from the package**, do not publish them: `php artisan vendor:publish --tag=atrium-migrations` re-dates every file, and `migrate` would then try to create the `atrium_*` tables you already have. Copy them with their original names instead, so your `migrations` table already lists them and `migrate` skips them:

```bash
cp vendor/refactor-circus/atrium/database/migrations/*.php database/migrations/
php artisan migrate   # nothing to run for Atrium
```

**On a new install**, publish them, then migrate:

```bash
php artisan vendor:publish --tag="atrium-migrations"
php artisan migrate
```

### Keen 3.1 is required, and its migrations are published too

Atrium 3.2 requires `refactor-circus/keen` `^3.1`. Keen 3.1 also stops loading its migrations, so `php artisan migrate` no longer creates or updates Keen's tables (`keen_entries` and `keen_chain`) by itself. Treat them as Atrium's above: if you already ran them from the package, copy them with their original names instead of publishing them; on a new install, publish them with the `keen-migrations` tag.

```bash
# Already ran Keen's migrations from the package:
cp vendor/refactor-circus/keen/database/migrations/*.php database/migrations/

# New install:
php artisan vendor:publish --tag="keen-migrations"
php artisan migrate
```

When a later release adds a migration, bring in only that file. `vendor:publish --tag=atrium-migrations` skips a file only when one with its original name is already in `database/migrations`, so after a publish (which re-dated the files) running it again would publish every migration a second time.

## Upgrading to 3.0 from 2.x

Atrium 3.0 is built on Keystone 3.0 and Keen 3.0, with the rest of the suite. Keen records Atrium's dashboard changes and serves Atrium's history, behind a permission of Atrium's own, and Cortex 3 offers Atrium's MCP server to its agents. Atrium's JSON API, its page and its front end do not change. Work through these steps in order; the [CHANGELOG](CHANGELOG.md) lists every change.

### 1. Require Atrium 3 and run Keen's migrations

```bash
composer require refactor-circus/atrium:^3.0
php artisan migrate
php artisan route:cache   # only if you cache routes
```

Atrium 3 brings `refactor-circus/keystone` `^3.0` and `refactor-circus/keen` `^3.0` with it. Keystone 3 keeps only generic helpers, and Composer installs it only once every suite package you use has its own release on Keystone 3, so upgrade your suite packages together. Atrium does not require Cortex.

`php artisan migrate` runs Keen's migrations with your own: the audit log (`keen_entries`) and its hash chain (`keen_chain`). To use other table names, set `keen.tables` before migrating. Keen signs in through Laravel Passport, which Atrium already requires.

### 2. Grant `atrium.audit.view`

Atrium's history is guarded by a new ability, `atrium.audit.view`. It is defined in Keystone's `Abilities` with Atrium's other abilities and granted to `admin` by default.

- **With Guardian** (or another role store), run `php artisan guardian:sync-permissions`, then grant `atrium.audit.view` to your existing roles that should read the history. Built-in roles seeded afterwards get the defaults.
- **Without a role store**, define it on the Gate in a service provider:

  ```php
  use Illuminate\Support\Facades\Gate;

  Gate::define('atrium.audit.view', fn ($user) => $user->is_admin);
  ```

Atrium gives Keen this rule (`Keen::authorizeHistory('atrium', …)` in `AtriumServiceProvider::boot()`):

| Who asks | for | Answer |
| --- | --- | --- |
| A guest | anything | Refused (401) |
| A signed-in user | the whole history | Allowed with `atrium.audit.view`, asked like `atrium.view`: the role store, then the Gate. While `atrium.authorization.enabled` is off, every signed-in user has it. |
| A signed-in user | one dashboard's history | That dashboard's `view` policy (its owner and the audiences it is shared with) |
| A signed-in user | a deleted dashboard's history | `viewAny` on its class |

The history shows who changed which dashboard: grant `atrium.audit.view` only to people who may see that.

### 3. Atrium's history is served by Keen

Keen serves Atrium's history; Atrium declares no route or tool for it.

- **The route.** `GET atrium/api/history` (`GET {atrium.routes.prefix}/history`, Keen's `atrium.history.index`) sits in Atrium's API group, behind `atrium.routes.middleware`. It answers Atrium's audit entries, newest first and cursor paginated, filtered by `subject_type` with `subject_id` (one dashboard's history), `action`, `per_page` and `cursor`. A refused user gets 403.
- **The tool.** `list-atrium-history-tool` on Atrium's MCP server takes the same filters, follows the same rule and answers the same entries.
- **Keep `Authorize::class` in `atrium.routes.middleware`**, last, after your guard: the history route runs behind that middleware like Atrium's own routes, so `Authorize` keeps everyone without `atrium.view` away from it, and the guard keeps guests out.
- **Serving less.** Keen's `keen.history` config serves every package's history: `enabled` (`KEEN_HISTORY_ENABLED`), `routes`, `mcp`, and `except` (`['atrium']` serves Atrium's neither). Setting `atrium.audit.enabled` (`ATRIUM_AUDIT_ENABLED`) to `false` keeps Atrium's dashboard changes out of Keen's log, answers the route with 404 and unlists the tool.
- **Cached routes.** Keen reads `keen.history` once at boot: re-run `php artisan route:cache` after changing it.

### 4. Cortex and `ATRIUM_CORTEX_ENABLED`

With refactor-circus/cortex 3 installed, Cortex offers Atrium's MCP server to its agents while `atrium.cortex.enabled` is on, which it is by default. Each tool then runs as the user the agent acts for, with its route's authorization. Besides reading dashboards, agents can reach the tools that write and share them: `atrium-dashboards-store`, `atrium-dashboards-update`, `atrium-dashboards-destroy`, `atrium-dashboards-layout`, `atrium-dashboards-clone`, `atrium-dashboards-shares-store`, `atrium-dashboards-shares-update` and `atrium-dashboards-shares-destroy`.

To keep agents off Atrium's tools, set it in your `.env` (read as a boolean, so `false` or `off` works):

```dotenv
ATRIUM_CORTEX_ENABLED=false
```

A `config/atrium.php` published from 2.x has no `cortex` section: Laravel fills it in from Atrium's defaults, so the env variable works as it is. To set it in the file, add the section after `audit`, or republish with `php artisan vendor:publish --tag=atrium-config --force`:

```php
'cortex' => [
    'enabled' => filter_var(env('ATRIUM_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
],
```

### 5. `atrium.routes.middleware` must be a list

Keystone 3 reads `atrium.routes.middleware` only when it is a list of strings. A single string (`'auth:api'`), a keyed array or a list holding anything else (a closure, an object) now falls back to `['api', 'auth:api']`, which drops `Authorize` and so the `atrium.view` check on every API route, plugin routes and the history route included. Keep it a list of middleware names ending in `Authorize::class`:

```php
'routes' => [
    'middleware' => ['api', 'auth:api', Authorize::class],
],
```

### 6. Front-end modules need no rebuild

The shared modules keep `ATRIUM_SHARED_API` `2.0`, `Atrium::API_VERSION` and `openapi.json` are unchanged, and the page loads the same prebuilt front end, so a module built against the Atrium 2.1 SDK (`github:refactor-circus/atrium#v2.1.0&path:ui/sdk`) keeps loading: no rebuild and no new SDK.

### For code that extends Atrium

- `RefactorCircus\Atrium\Support\ServiceProvider::loadApiRoutesFrom()` takes Keystone 3's `(string|Closure $routes, ?Package $package = null)`: a subclass overriding it must match.
- A package or app that used Keystone 2's audit and history classes moves them to Keen's names: see Keen's and Keystone's upgrade guides.
