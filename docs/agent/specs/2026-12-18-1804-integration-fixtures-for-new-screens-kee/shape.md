# Integration fixtures for new screens, Keen 4 — Shaping Notes

## Scope

A follow-up job in Atrium only, on the owner's brief (no backwards compatibility needed):

1. **Guardian fixture.** Guardian's merged manifest (action approvals + OAuth) declares two screens Atrium's fixture lacks: `guardian.approvals` (the staff Approvals screen drafted in Guardian spec 2026-12-18-1224, `drafts/atrium-approvals/`) and `guardian.oauth-clients` (Guardian spec 2026-12-18-1305, carried in its `AWAITING_FIXTURE`). Update `tests/Fixtures/Manifests/guardian/integration.json` to the merged manifest and regenerate `ui/sdk/test/fixtures/integrations/guardian.json` with `UPDATE_FIXTURES=1`; record what Guardian must change afterwards.
2. **Contract fixtures for new modules.** Callsheet and Heckler ship Atrium modules. Add their manifest copies, an `{Pkg}IntegrationTest` modelled on `PolycartIntegrationTest`, and their `integrations/{pkg}.json` fixtures. BoxOffice and Almanac modules are still being built: follow-ups.
3. **Shell actions.** Heckler asked for a module-declared shell action (a global "Send feedback"). It fits the integration contract the way search sources do (manifest list → shell list of the active integrations → component the module registers), so it is implemented. Heckler's two other asks (widget declarations carrying options, `$config` reading nested maps) are recorded as follow-ups.
4. **Keen 4.** Keen 4 stops injecting history: Atrium opts in with `atrium.keen.history.routes` / `.mcp` (strict booleans, default true), `Keen::historyRoutes('atrium')` in its API group and `Keen::historyTools('atrium')` in `AtriumServer::createContext()`. Atrium calls no `redact()` (it registers no audit hooks), so nothing to move to `redactFor()`. Fix the tests that expected injection.
5. **Tests make no stray HTTP.** `Http::preventStrayRequests()` in the test base.
6. **Local install.** Atrium's committed `composer.json` already requires Keystone `^3.0`; the stale, gitignored `composer.local.json` in the main checkout still says `^2.0@dev` and worktrees copy it. `bin/composer-local.php` regenerates it but keeps stable constraints that a linked dev checkout cannot meet, so it now adds `@dev` to the linked packages' constraints.

## Decisions

Every choice below was decided during build, pending owner review.

- **D-1 Merged Guardian manifest.** Built from the OAuth worktree's `atrium/src/integration.json` (adds the "OAuth clients" nav item, sort 69, and `guardian.oauth-clients`) plus the approvals draft's `integration.json` hunk (`guardian.approvals`, list, `/guardian/approvals`, appended last, and the "Action approvals" nav item). Both drafts gave their nav item sort 69; Action approvals takes **70** so the order does not hang on declaration order.
- **D-2 Shell actions** are a manifest list `actions` (`key` starting `{pkg}.`, `label`, `icon`, optional `component` defaulting to the key), sent by the shell as `actions` (`key`, `integration`, `label`, `icon`, `component`) for active integrations only. The SDK registers components under `shellActions` (`defineAtriumModule({ shellActions })`, `useAtrium().shellAction()`); the top bar shows one button per listed action whose component is registered, and opens the component in a slide-over that it may close by emitting `close`. An unregistered action is not shown (no fallback card in the top bar).
- **D-3 Keen's history** route is loaded from `AtriumServiceProvider::boot()` in Atrium's API group, behind `ForceJsonResponse` like every Atrium route; the tool is added in `AtriumServer::createContext()`, behind ToolSearch with the rest. The arch rule "Atrium uses Keen only in its service provider" now allows `AtriumServer` too.
- **D-4 Flags** `atrium.keen.history.routes` (`ATRIUM_KEEN_HISTORY_ROUTES`) and `.mcp` (`ATRIUM_KEEN_HISTORY_MCP`), both `filter_var(..., FILTER_VALIDATE_BOOLEAN)` and on by default: Atrium's API and MCP are signed-in surfaces.
- **D-5** Callsheet and Heckler join the namespaces Atrium may not use (ArchTest, NoPackageCodeTest).

## Context

- **Visuals:** none; the shell action is a top-bar `UButton` opening a `USlideover`.
- **References:** see references.md.
- **Product alignment:** Atrium knows no package (D-090); fixtures are its contract with the modules.

## Standards

- atrium/integrations — manifest format, fixtures, gating, shell lists of active integrations.
- atrium/components — the top-bar button and slide-over compose Nuxt UI.
- atrium/domains — integrations domain layout; value objects for declarations.
- architecture/configuration — the two new flags.
- http/resources — the shell payload and its schema.
- testing/arch-tests — the Keen and package-namespace arch rules.
- testing/test-layers — contract fixtures under `UPDATE_FIXTURES=1`.
