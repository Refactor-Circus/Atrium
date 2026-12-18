# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| tests/Feature/Integrations/PolycartIntegrationTest.php | Model for Callsheet and Heckler tests | gating, API base, declarations, `assertMatchesFixture()` |
| tests/Fixtures/Integrations/IntegrationFixture.php | Fixture process | `installed()`, `register()`, `UPDATE_FIXTURES=1` |
| src/Domains/Integrations/Data/SearchSourceDeclaration.php, ShellResource::sources() | Closest analogue of a shell action | manifest list → declaration → shell list for active integrations |
| ui/sdk/src/registry.ts, ui/sdk/src/runtime/module.ts | Module registration | `searchSources` map and `searchSource()` |
| ui/sdk/src/components/AtriumTopbar.vue | Where actions render | `#right` slot of `UDashboardNavbar` |
| Guardian--2026-12-18-1305-oauth-authorization-and-resource-server/atrium/src/integration.json | Guardian OAuth manifest | `guardian.oauth-clients`, `AWAITING_FIXTURE` in atrium/test/integration.test.ts |
| Guardian--2026-12-18-1224-action-approvals/docs/agent/specs/2026-12-18-1224-action-approvals/drafts/atrium-approvals/ | Approvals draft screen | `tracked.diff` integration.json hunk, `guardian.approvals` |
| Callsheet--2026-12-18-1407-callsheet-surfaces-atrium-openapi-typesc/atrium/src/integration.json, config/callsheet.php | Callsheet manifest and routes config | API base `callsheet`, routes on by default |
| Heckler--2026-12-18-1309-heckler-v1-capture-triage-file-and-sync/atrium/src/integration.json, config/heckler.php, decisions.md Q-5 | Heckler manifest, routes, and its Atrium asks | API base `api/heckler`; shell action, widget options, nested `$config` maps |
| Keen--2026-12-18-1750-history-is-opt-in-per-package/UPGRADE.md, src/Keen.php | Keen 4 opt-in | `historyRoutes()`, `historyTools()`, `{key}.keen.history.*` read as strict `true` |
