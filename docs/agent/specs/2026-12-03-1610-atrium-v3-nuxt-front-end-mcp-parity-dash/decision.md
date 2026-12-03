# Decision

Status: approved (in session, after the last factory run returned needs-decision at review round 1)

- Last run wf_434f334f-ef2: review round 1 fixed the major (an editor's layout save deleted the owner's placements of widgets the editor cannot use) and the minors (settings of unusable placements, MCP config defaults, domains.md top level). Its one question became D-017; the standards-feedback row was added in session.
- Gates, run in session on the job branch: `composer test` (Pest 1959 passed, 1 skipped; PHPStan; Pint), `composer lint:check`, `vendor/bin/ringside check`, and `composer test:ui` (SDK Vitest 286, app browser tests 14). The factory gate runs only `composer test`, so `composer test:ui` was run by hand (pnpm 10.18.0 via npx).
- Nit left: `CloneDashboardRequest` serves `DashboardCloneController::store`; naming would say `StoreDashboardCloneRequest` (`SaveDashboardLayoutRequest` is precedent).
- Breaks by design (D-009): suite modules built for shared API 1.x are refused until rebuilt against the v3 SDK; each is its own spec. Suite packages' move to Passport is their own spec too (D-008).
