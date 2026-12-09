# Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Goal

Build Atrium on Keystone 3.0 so it can be released as **v3.0.0** with the rest of the suite (issue #24). Atrium calls none of the APIs Keystone 3 removed; the work is the constraint, one signature break, one test that imports removed classes, and documenting what Keen 3 and Cortex 3 now do to Atrium from the outside.

## Acceptance criteria

### Dependencies

1. `composer.json` requires `refactor-circus/keystone` `^3.0`. `refactor-circus/keen` and `refactor-circus/cortex` appear in neither `require` nor `require-dev`, and `require` keeps exactly PHP, Laravel, `laravel/mcp`, `laravel/passport` and Keystone (the existing ArchTest and `NoPackageCodeTest` stay unchanged and green).
2. `extra.branch-alias.dev-main` is `3.0.x-dev`.

### Code

3. `RefactorCircus\Atrium\Support\ServiceProvider::loadApiRoutesFrom()` has Keystone 3's signature, `(string|Closure $routes, ?Package $package = null): void`, and passes `$package` to the parent inside the `ForceJsonResponse` group. Existing tests prove the group is unchanged: `ConfiguredPathTest`, `RoutesApiTest` and `AuthApiTest` pass with no edit to their assertions.
4. `tests/Feature/HistoryRemovedTest.php` imports nothing from `RefactorCircus\Keystone\Audit`. It still asserts that `/atrium/history/billing` resolves to `atrium.app`, that `atrium.history.show` does not exist, that the history controller, provider, views and audit components are absent, and that `Plugin` has no `historyNavItem()`.
5. This command prints nothing in the worktree: `grep -rnE 'Keystone\\(Audit|Cortex)\\|UnauditedActionEvent|HistoryController::|ListHistory|withoutHistory|loadHistoryRoutes|->registerCortex\(|authorizeHistory|->audits\(' src config workbench routes resources README.md UPGRADE.md tests`.
6. `config/atrium.php` keeps its `audit` section and `ConfigShape::assertFollowsSuitePattern('atrium', ...)` passes on Keystone 3. The `audit` banner says that with Keen 3 installed, Keen records Atrium's dashboard changes and serves Atrium's history (`GET {atrium.routes.prefix}/history` and `list-atrium-history-tool`), and that `enabled` false also hides them.
7. Nothing under `ui/` or `dist/` changes; `ATRIUM_SHARED_API` and `Atrium::API_VERSION` keep their values, so modules built against Atrium 2.1 keep loading.

### Release docs

8. `CHANGELOG.md` "Unreleased" starts with "To be released as v3.0.0" and has:
   - **Breaking:** requires Keystone `^3.0` (an app upgrades its suite packages together); `routes.middleware` set to anything but a list of strings now falls back to `api`, `auth:api` (Keystone 3), dropping `Authorize`.
   - **Changed:** with Keen 3, Atrium's history route and MCP tool come from Keen; with Cortex 3, Atrium's MCP server is offered to Cortex agents unless `atrium.cortex.enabled` is false.
9. A new `UPGRADE.md` has "Upgrading to 3.0 from 2.x" for Atrium's users covering: requiring `refactor-circus/atrium:^3.0` with Keystone 3 (and Keen/Cortex 3 if installed); no code or data change; history now served by Keen (route, tool, `keen.history` config, `atrium.audit.enabled`, keep `Authorize` in `atrium.routes.middleware`); Cortex registration automatic and how to switch it off; `routes.middleware` must be a list; front-end modules need no rebuild. `tests/Feature/DocsTest.php` asserts the file has that heading and names `atrium.audit.enabled`, `list-atrium-history-tool` and `atrium.cortex.enabled`.
10. `README.md` points upgraders to `UPGRADE.md` (the "Upgrading?" line) and its "MCP server" and "The API" sections say what Keen 3 and Cortex 3 add. The Boost skill (`resources/boost/skills/atrium-development/SKILL.md`) says Atrium 3 and mentions the Keen history route/tool and Cortex offering; existing `DocsTest` assertions stay green.

### Done

11. `composer test` (Pint, PHPStan, type coverage, Pest) passes in the worktree installed on the Keystone 3 build.

## Design

- `src/Support/ServiceProvider.php`: add `use RefactorCircus\Keystone\Packages\Package;`, widen the signature, call `parent::loadApiRoutesFrom($routes, $package)`. No domain provider passes a package; the parameter only keeps the override compatible.
- `HistoryRemovedTest`: drop the anonymous `AuditTrail` binding (it only made "the page would have opened" true under 2.x). Registering the `billing` package and matching the route is enough.
- Docs only otherwise. No config keys are added.

## Out of scope

- Requiring Keen or Cortex, or adding Keen/Cortex PHP tests.
- Adding a `cortex` section to `config/atrium.php` (open question).
- Rebuilding `dist/`, bumping the SDK, `ATRIUM_SHARED_API` or `API_VERSION`; README SDK references stay `#v2.1.0` until the tag exists.
- Keen's Atrium module (history pages, `keen.history` section): Keen owns it.

## Risks and open questions

- Installs only against the unmerged Keystone 3 worktree; Keystone #21 must be tagged before release.
- Cortex 3 will offer Atrium's MCP server (dashboard write tools included) to agents by default, which 2.x never did. Whether Atrium should ship a `cortex` section (and with which default) is raised to the user.
