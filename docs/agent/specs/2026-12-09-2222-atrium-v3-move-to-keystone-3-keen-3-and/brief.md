Risk: high

## What changed
- Dependencies: `composer.json` now requires Keystone `^3.0` and Keen `^3.0` (Cortex is not required). It adds the Keen VCS repository, and the branch alias is `3.0.x-dev`.
- Code: `Support\ServiceProvider::loadApiRoutesFrom()` takes Keystone 3's `?Package` argument. `AtriumServiceProvider::boot()` registers `Keen::authorizeHistory('atrium', ...)`. The rule lives in the new `Support\Authorization\AtriumHistory`. `AtriumAbilities` gains `atrium.audit.view`, granted to `admin` by default.
- Config: `config/atrium.php` has a rewritten `audit` banner and a new `cortex` section (`ATRIUM_CORTEX_ENABLED`, default on).
- Testing helpers: `Testing\Parity` decides which routes are Atrium's by controller namespace (`Parity::owns()`), so Keen's `atrium.history.index` route is not treated as Atrium's API.
- Tests: the base `TestCase` loads Keen. `HistoryRemovedTest` no longer imports Keystone's Audit classes. New `HistoryPermissionTest`, extra `ConfigTest` and `DocsTest` cases, and ArchTest and NoPackageCodeTest updates allow Keen in one file only.
- Docs: `CHANGELOG.md`, a new `UPGRADE.md`, `README.md` and the Boost skill.
- Nothing under `ui/`, `dist/` or `openapi.json` changed.

## Why
Issue #24 and the spec: Atrium must build on Keystone 3 to ship as v3.0.0 with the rest of the suite. Atrium uses none of the APIs Keystone 3 removed, so the work is mostly constraints, one signature change, and one test that imported removed classes.
- D-001: add a visible `cortex` switch. It names the dashboard-writing MCP tools that Cortex 3 agents can reach.
- D-002: Keen becomes a hard requirement. Atrium registers its own history rule behind `atrium.audit.view`. A record's history needs that record's `view` policy, and a class-string subject needs `viewAny`.
- D-003: Keen is loaded in every test, and auditing is turned off only where query or write counts matter. There are no runtime guards around Keen.
- D-004: route ownership is decided by controller class, not by a hard-coded exclusion name. This replaces the spec's AC 12 exclusion entry, which D-004 supersedes.

## Look at
- `src/Support/Authorization/AtriumHistory.php:1`: the history authorization rule. It covers guests, the whole history, a model subject, a class-string subject, and the `Authorization::enabled()` off state. It is the security-relevant logic.
- `src/AtriumServiceProvider.php:67`: the only place Atrium names Keen. The `Keen::authorizeHistory` registration is here.
- `src/Testing/Parity.php`: `owns()`, the D-004 controller-based ownership check shared by Parity and the route tests.
- `config/atrium.php`: the `audit` and `cortex` banners. Check that the stated defaults and tool names are accurate.
- `composer.json:20`: the Keystone and Keen constraints, the VCS repository entry, and the branch alias.

## Tested
- AC 1, 2, 11: `tests/ArchTest.php` and `NoPackageCodeTest` cover the requirement list and Keen being used in one file only. The `composer.json` constraints, the cortex absence and the branch alias are covered only by the round-2 gate's manual check.
- AC 3: `ConfiguredPathTest`, `RoutesApiTest` and `AuthApiTest`.
- AC 4: `HistoryRemovedTest`.
- AC 6, 8: `ConfigTest`, which covers the cortex default and the env override, and ConfigShape.
- AC 9: `PermissionsTest`.
- AC 10: `HistoryPermissionTest` covers a guest (401), a user without the ability (403), a user with it (200), and an owner versus a stranger on one dashboard's history.
- AC 12: `Mcp/ParityTest` and `RoutesApiTest::test_keens_history_route_sits_in_the_group_but_is_not_atriums`.
- AC 13: `TestCase`, `DashboardApiTest` and `SharingMigrationTest`.
- AC 14 to 16: `DocsTest`. The CHANGELOG and README content is covered only by that test and by review.
- AC 5 and 7 were checked by the gate: the grep prints nothing and no `ui/`, `dist/` or `openapi.json` paths are in the diff.
- AC 17: round 2 gate PASS. PHPStan, Pint and type coverage are clean, and Pest ran 2012 tests (2011 passed, 1 skipped).

## Risks
- Dependency and release ordering: this installs only against the unmerged Keystone 3 and Keen 3 builds. Keystone #21 and Keen #15 must be tagged before Atrium is released.
- Breaking for consumers: the suite packages must be upgraded together. History now needs `atrium.audit.view`. A non-list `routes.middleware` falls back to `api`, `auth:api` and drops `Authorize`.
- Cortex 3 offers Atrium's MCP server, including the dashboard write tools, to agents by default. Operators must set `ATRIUM_CORTEX_ENABLED=false` to opt out.
- Keen is a hard dependency. Any consumer whose Foundry or RingMaster setup pins Keystone 2 cannot install this version.
- Open: nothing from the gate. No findings are left (nits: 0).
