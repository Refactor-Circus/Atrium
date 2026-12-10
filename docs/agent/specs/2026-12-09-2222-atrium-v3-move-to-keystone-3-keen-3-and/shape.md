# Atrium v3: move to Keystone 3, Keen 3 and Cortex 3 — Shaping Notes

## Scope

A dependency migration released as **v3.0.0**, in lockstep with the suite (issue #24). Keystone 3.0 keeps only generic helpers; audit and history move to Keen 3.0, the Cortex integration to Cortex 3.0.

Atrium uses none of the removed APIs in `src/`: no `registerCortex()`, `loadHistoryRoutes()`, history tool, `withoutHistory()`, `authorizeHistory()`, `audits()`, `Audit\*` or `UnauditedActionEvent`. Its UI shows history only through Keen's own Atrium module (manifest `keen.history`, pages under `/keen/`), which reads Keen's API. So the work is:

1. `refactor-circus/keystone` `^2.1` -> `^3.0`; `extra.branch-alias.dev-main` `2.0.x-dev` -> `3.0.x-dev`.
2. Fix the one compile break: `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes)` overrides Keystone's method, which 3.0 widens to `(string|Closure $routes, ?Package $package = null)`.
3. `tests/Feature/HistoryRemovedTest.php` imports the removed `Keystone\Audit\*` classes: keep its promises without them.
4. Docs: CHANGELOG "Unreleased" (to be released as v3.0.0), a new `UPGRADE.md`, README and the Boost skill.

## Decisions

- **No Keen in `require`.** Atrium emits no audit hooks or `Auditable`/`UnauditedActionEvent` events and had no `authorizeHistory()` rule; Keen records its action events whenever installed. Atrium stays "requires only Keystone among the suite packages" (ArchTest and NoPackageCodeTest keep that promise).
- **No Cortex/Keen in `require-dev`.** Atrium has no Cortex test and no Keen PHP test; its Keen/Cortex integration tests use manifest fixtures.
- **Config unchanged.** Keep the `audit` section (Keen reads `atrium.audit.enabled`). Atrium has no `cortex` section; Cortex 3 treats an absent section as on (see open question in the report). `atrium.routes.middleware` is already a list of strings.
- **Front-end contract unchanged.** `ATRIUM_SHARED_API` and `Atrium::API_VERSION` stay, so modules built against Atrium 2.1 (Keen's, Cortex's, ...) keep loading.
- **New neighbour behaviour is documented, not fought.** With Keen 3 installed, Keen serves `GET atrium/api/history` (`atrium.history.index`, behind Atrium's `routes.middleware`, so `Authorize` guards it) and adds `list-atrium-history-tool` to Atrium's MCP server. With Cortex 3 installed, Cortex offers Atrium's MCP server to its agents unless `atrium.cortex.enabled` is false.

## Context

- **Visuals:** none.
- **References:** see references.md.
- **Product alignment:** Atrium hosts package UIs and names no package in PHP; the suite moves major together.

## Standards Applied

- architecture/dependencies — Keystone is the only suite requirement; Keen/Cortex stay out of `require`.
- architecture/service-providers — the `loadApiRoutesFrom()` override in Atrium's base provider.
- architecture/configuration — `audit` section kept; no new keys.
- architecture/public-api — major release, UPGRADE guide for removed/changed behaviour.
- atrium/domains, atrium/integrations (local) — route loading through Keystone's group; Keen's history UI is Keen's module.
- testing/test-layers, testing/arch-tests — the rewritten history test and existing arch rules.
