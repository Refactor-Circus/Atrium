# Verification: Integration fixtures for new screens, Keen 4

Date: 2026-12-18 · Result: PASS

Dependencies were linked locally (gitignored `composer.local.json`): Keen 4.0 from `Keen--2026-12-18-1750-history-is-opt-in-per-package` (as `4.0.x-dev`), Keystone from `Keystone--2026-12-18-1414-mcp-schemas-accept-json-objects` (as `3.0.x-dev`).

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: merged Guardian manifest | pass | tests/Fixtures/Manifests/guardian/integration.json; GuardianIntegrationTest "declares the eleven nav items…", "declares the 17 screens…" |
| Criterion 2: Guardian fixture regenerated | pass | ui/sdk/test/fixtures/integrations/guardian.json; GuardianIntegrationTest "writes its declarations to the layer fixture" |
| Criterion 3: Callsheet and Heckler fixtures | pass | tests/Feature/Integrations/CallsheetIntegrationTest.php, HecklerIntegrationTest.php (gating, API base, declarations, options, fixture); ManifestTest "accepts each suite manifest" (callsheet, heckler) |
| Criterion 4: no Callsheet/Heckler code | pass | tests/ArchTest.php "atrium uses no suite package's code"; NoPackageCodeTest NO_PACKAGE_CODE_NAMESPACES |
| Criterion 5: `actions` in the manifest | pass | ui/sdk/schema/integration.schema.json `shellAction`; IntegrationManifests::rules(); manifest.mjs rules(); cases.json "an action key outside the package", "an action declared twice", "an action with an unknown field" (ManifestTest "refuses each shared invalid case", ui/sdk/test/manifest.test.ts) |
| Criterion 6: shell `actions` | pass | ShellApiTest "lists the global actions of active integrations…", "leaves out the actions of an integration that is not active…", "answers with the exact shell structure"; ContractFixturesTest shell and shell-integrations fixtures; OpenApiTest |
| Criterion 7: SDK registration and top bar | pass | ui/sdk/test/shell-actions.test.ts (all four) |
| Criterion 8: flags | pass | KeenHistoryOptInTest "both flags are on by default…", "read their env values as booleans"; ConfigTest "documents the Keen history opt-in flags" |
| Criterion 9: history route | pass | KeenHistoryOptInTest "route sits in atriums group…" / "absent while the flag is off"; HistoryPermissionTest; RoutesApiTest; ParityTest |
| Criterion 10: history tool | pass | KeenHistoryOptInTest "tool is on the server once…" / "not on the server while the flag is off" |
| Criterion 11: Keen ^4.0 and docs | pass | NoPackageCodeTest "requires only PHP, Laravel, …"; DocsTest "has the Keen 4 upgrade guide…", "documents the Keen history flags…" |
| Criterion 12: stray requests | pass | tests/TestCase.php setUp() `Http::preventStrayRequests()`; full suite green with it |
| Criterion 13: composer-local `@dev` | pass | bin/composer-local.php; regenerated manifest gives `^4.0@dev` / `^3.0@dev` for the linked Keen and Keystone (checked by hand, no test: the script has none) |
| Tasks | pass | every box ticked |
| Full gate | pass | `composer test` exit 0 (PHPStan 0 errors, Pint, type coverage 100%, Pest 2050 passed, 1 skipped) |
| Front-end gate | pass | `composer test:ui` exit 0 (with pnpm 10.18.0, the pinned version, on PATH; the machine's default pnpm 12 fails `test:consumer` with ERR_PNPM_IGNORED_BUILDS, unrelated to this change); dist/ and ui/workbench/dist rebuilt and committed |
| Standards drift | pass | `vendor/bin/ringside check` passed (after `ringside sync`) |

## Follow-ups

- **Guardian** (its own spec): pin the Atrium SDK at this commit or later; drop `AWAITING_FIXTURE` (`guardian.oauth-clients`) from `atrium/test/integration.test.ts` and update its counts (17 screens, 11 nav items, nav path list adds `/guardian/oauth-clients`, `/guardian/approvals`); land the drafted approvals screen from `docs/agent/specs/2026-12-18-1224-action-approvals/drafts/atrium-approvals/` (`tracked.diff`: `atrium.ts` `'guardian.approvals': 'guardian-approvals'`, `routes.ts`, `pages/approvals/index.vue`, locale strings, test support, `approvals.test.ts`) with its `integration.json` hunk, giving the "Action approvals" nav item **sort 70** (the OAuth clients item keeps 69). Guardian's manifest must then equal `tests/Fixtures/Manifests/guardian/integration.json` here.
- **Callsheet, Heckler**: their manifests here are copies of the unmerged worktrees; re-copy once merged. Heckler may now declare `actions: [{ "key": "heckler.send", "label": "Send feedback", "icon": "i-lucide-message-square-plus" }]` and register the component in `shellActions`.
- **Heckler's other asks**: widget declarations carrying options, and `$config` reading nested maps (`heckler.types.*.label`); not done, each its own Atrium spec.
- **BoxOffice, Almanac**: add manifests, `{Pkg}IntegrationTest` and fixtures once their modules land.
- **Cortex**: Atrium's `tests/Fixtures/Manifests/cortex/integration.json` is behind Cortex main (virtual servers nav item and four screens); refresh it with its test.
- **Main checkout**: its gitignored `composer.local.json` still says Keystone `^2.0@dev`; run `composer local:update` there (regenerates it with the new script) when convenient.
- **Release**: requiring Keen ^4.0 is a breaking dependency bump; the branch alias stays `3.2.x-dev` pending the owner's release decision.
