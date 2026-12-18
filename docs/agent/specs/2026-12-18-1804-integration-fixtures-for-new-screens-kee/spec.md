# Integration fixtures for new screens, Keen 4

## Goal

Atrium's integration contract covers Guardian's new Approvals and OAuth clients screens and the Callsheet and Heckler modules, lets a module declare a global shell action, and runs on Keen 4, where Atrium opts in to its own history route and tool.

## Acceptance criteria

1. `tests/Fixtures/Manifests/guardian/integration.json` is Guardian's merged manifest: it declares `guardian.oauth-clients` (list, `/guardian/oauth-clients`) and `guardian.approvals` (list, `/guardian/approvals`) and the "OAuth clients" (sort 69) and "Action approvals" (sort 70) nav items, 17 screens and 11 nav items in all.
2. `ui/sdk/test/fixtures/integrations/guardian.json` is regenerated from it and `GuardianIntegrationTest` asserts both new screens and nav items.
3. Callsheet's and Heckler's manifests are in `tests/Fixtures/Manifests/{callsheet,heckler}/`, pass the schema and rules, and `CallsheetIntegrationTest` and `HecklerIntegrationTest` cover gating, the API base, the declarations (nav, widgets, search sources, screens with their resolved options) and write `ui/sdk/test/fixtures/integrations/{callsheet,heckler}.json`.
4. Atrium's PHP may not use `RefactorCircus\Callsheet` or `RefactorCircus\Heckler` (ArchTest, NoPackageCodeTest).
5. A manifest may declare `actions`: each `{key, label, icon?, component?}`, `key` matching `{pkg}.` and unique; the schema, PHP rules and the SDK validator refuse a foreign or duplicate key at the same JSON pointer (`cases.json`).
6. The shell sends `actions`: each active integration's actions as `{key, integration, label, icon, component}`, in integration key order then manifest order; an inactive integration's actions are not sent. The shell fixture and `ShellResource::schema()` (OpenAPI, SDK client) include it.
7. The SDK registers shell action components (`shellActions` in `defineAtriumModule`, `useAtrium().shellAction(key, component)`); the top bar shows a button per listed action whose component is registered, opens the component in a slide-over on click, and closes it when the component emits `close`. An action whose component is not registered shows nothing.
8. `atrium.keen.history.routes` and `atrium.keen.history.mcp` exist, default `true`, read as booleans from `ATRIUM_KEEN_HISTORY_ROUTES` / `ATRIUM_KEEN_HISTORY_MCP`.
9. With `atrium.keen.history.routes` true, Keen's `atrium.history.index` (`GET {prefix}/history`) is in Atrium's API group behind its middleware; set to `false`, the route is absent.
10. With `atrium.keen.history.mcp` true, `list-atrium-history-tool` is on Atrium's MCP server (once, however often the context is built); set to `false`, it is not.
11. `composer.json` requires `refactor-circus/keen` `^4.0`; the docs (README, UPGRADE, CHANGELOG, Boost skill, config comments) describe the opt-in flags.
12. The test base calls `Http::preventStrayRequests()`.
13. `bin/composer-local.php` adds `@dev` to the constraint of every package it links from a sibling checkout, so a worktree's local install resolves the checkout.

## Design

- **Guardian:** copy of the merged manifest (shape D-1); `GuardianIntegrationTest` counts and order updated; fixture regenerated.
- **Callsheet / Heckler:** manifest copies verbatim from the package worktrees; tests on `PolycartIntegrationTest`'s shape. Callsheet's API base comes from `callsheet.routes.prefix` (`callsheet`, on as shipped); Heckler's from `heckler.routes.prefix` (`api/heckler`).
- **Shell actions:** `Domains\Integrations\Data\ShellActionDeclaration` (value object like `SearchSourceDeclaration`, key matching `Screen` dotted pattern); `RegisteredIntegration::$actions`; `IntegrationRegistry` builds them; `IntegrationManifests` checks prefix and duplicates; `ShellResource` sends `actions`; schema JSON, `manifest.mjs`, `cases.json`, SDK types (`AtriumShell['actions']`, `AtriumShellAction`), registry, module definition, testing helper and `AtriumTopbar`/a new `AtriumShellActions.vue`; `MODULES.md` §8 documents it.
- **Keen 4:** config section `keen.history`; `AtriumServiceProvider::boot()` loads `Keen::historyRoutes('atrium')` through Keystone's `loadApiRoutesFrom()` inside `ForceJsonResponse`; `AtriumServer::createContext()` sets `$this->tools = [ToolSearch::class => [...self::TOOLS, ...Keen::historyTools('atrium')]]`.

## Out of scope

- Guardian, Callsheet, Heckler, BoxOffice and Almanac changes (each its own spec in its package).
- Widget declarations carrying options and `$config` reading nested maps (Heckler's other asks): follow-ups.
- Adding Callsheet/Heckler to the workbench `DemoSuite`.

## Risks and open questions

- The Guardian and Keen sources are unmerged worktrees; once they merge, the fixture copies must be compared again.
- Shell action placement (top bar only, slide-over host) is a first cut pending owner review.
