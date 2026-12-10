# Decisions

## D-001: Should Atrium ship a `cortex` section in `config/atrium.php`?
- Choice: Yes, option (b): `cortex.enabled` (env `ATRIUM_CORTEX_ENABLED`), on by default, matching the suite pattern. Its banner names the dashboard-writing MCP tools Cortex agents can reach. It must pass `ConfigShape` and is covered by a test.
- Rationale: A visible, env-driven switch matching the other packages; Cortex 3 treats an absent section as on anyway.
- Date: 2026-12-09
- Raised by: spec review (risk)

## D-002: How is Atrium's history guarded under Keen 3?
- Choice: Every package has its own history permission, registered with Keen. Atrium requires `refactor-circus/keen ^3.0` and calls `Keen::authorizeHistory('atrium', …)` from `boot()`. The whole history needs `atrium.audit.view`, defined through Keystone's `Abilities` like Atrium's other abilities; one record's history needs that record's `view` policy; a class-string subject needs `viewAny`. ArchTest and NoPackageCodeTest allow Keen. A standards-feedback row only if the installed dependencies standard objects.
- Rationale: User decision for the whole suite. Keen requires only Keystone, so there is no cycle.
- Date: 2026-12-09
- Raised by: coordinator (suite v3 decisions)

## D-003: How do Atrium's tests run with Keen required?
- Choice: The base `TestCase` loads Keen's provider. Tests where query or write counts matter turn auditing off. No runtime guards (`class_exists()` or similar) around Keen.
- Rationale: Keen is a hard requirement now, so the suite tests it as installed.
- Date: 2026-12-09
- Raised by: coordinator (suite v3 decisions)

## D-004: Keen's `atrium.history.index` sits in Atrium's API group; how do Parity and the route tests (AuthApiTest, RoutesApiTest, ParityTest) tell it apart?
- Choice: Ownership by controller, not name: a route is Atrium's API when its action's controller class is under `RefactorCircus\Atrium\` (plugins' `atrium.plugins.*` stay excluded as before). `Parity::EXCLUDED` goes back to the page, assets and MCP routes; no entry for Keen's route. Parity's `apiRoutes()` and the three tests share that one check.
- Rationale: user asked for the root fix: a hard-coded exclusion breaks again when any other package hooks a route into Atrium's group.
- Date: 2026-12-09
- Raised by: build (group 1)
