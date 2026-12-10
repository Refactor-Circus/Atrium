# Tasks: Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Group 1: Keystone 3, Keen 3 and the code
depends on: none
files: composer.json, src/Support/ServiceProvider.php, src/AtriumServiceProvider.php, src/Support/Authorization/AtriumAbilities.php, src/Support/Authorization/AtriumHistory.php, src/Testing/Parity.php, config/atrium.php, workbench/app/OpenApi/AtriumOpenApi.php, tests/TestCase.php, tests/ArchTest.php, tests/Feature/HistoryRemovedTest.php, tests/Feature/HistoryPermissionTest.php, tests/Feature/PermissionsTest.php, tests/Feature/ConfigTest.php, tests/Feature/Integrations/NoPackageCodeTest.php, tests/Feature/Api/DashboardApiTest.php, tests/Feature/Dashboard/SharingMigrationTest.php, tests/Feature/Api/AuthApiTest.php, tests/Feature/Api/RoutesApiTest.php, tests/Feature/Mcp/ParityTest.php
criteria: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13

- [x] 1.1 Write and adjust tests first:
  - `HistoryPermissionTest` (AC 10) through `GET atrium/api/history`: guest 401, no ability 403, `atrium.audit.view` 200, one dashboard's history for its owner and refused to a stranger, a class-string subject via `viewAny`;
  - `PermissionsTest`: three abilities, `atrium.audit.view` granted to `admin`;
  - `ConfigTest`: `cortex.enabled` default true, `ATRIUM_CORTEX_ENABLED=false` off, ConfigShape passes;
  - `HistoryRemovedTest` without `Keystone\Audit\*` imports and the `AuditTrail` binding;
  - ArchTest and `NoPackageCodeTest`: Keystone and Keen required; `RefactorCircus\Keen` allowed only in `AtriumServiceProvider`;
  - `TestCase` loads `KeenServiceProvider`; `DashboardApiTest` and `SharingMigrationTest` counting tests set `atrium.audit.enabled` false.
- [x] 1.2 `composer.json`: keystone `^3.0`, keen `^3.0`, `extra.branch-alias.dev-main` `3.0.x-dev`.
- [x] 1.3 `src/Support/ServiceProvider.php`: Keystone 3's `loadApiRoutesFrom()` signature, passing `$package` through.
- [x] 1.4 `AtriumAbilities::AUDIT_VIEW`; `AtriumHistory::allows()` (guest, whole history, model, class-string); `AtriumServiceProvider::boot()` registers it with `Keen::authorizeHistory('atrium', …)`.
- [x] 1.5 `config/atrium.php`: `cortex` section with its banner (dashboard-writing tools named); `audit` banner updated.
- [x] 1.6 Exclude `atrium.history.index` from `Parity::EXCLUDED` and the workbench OpenAPI document; confirm `openapi.json`, `ui/` and `dist/` unchanged and the AC 5 grep prints nothing.
- [x] 1.6b (D-004) Write tests first: ParityTest asserts `Parity::EXCLUDED` is `['atrium.app', 'atrium.assets', 'atrium.mcp']` and that a route in Atrium's group whose controller is outside `RefactorCircus\Atrium\` (Keen's `atrium.history.index`, and a fixture route) is not Atrium's API and needs no tool. Then make `Parity::apiRoutes()` select routes by controller namespace and expose that check (e.g. `Parity::owns(Route $route): bool`); AuthApiTest and RoutesApiTest use it instead of name lists. Revert any `atrium.history.index` entry in EXCLUDED.
- [x] 1.7 Run `vendor/bin/pest`; all green.

## Group 2: Release docs
depends on: 1
files: CHANGELOG.md, UPGRADE.md, README.md, resources/boost/skills/atrium-development/SKILL.md, tests/Feature/DocsTest.php
criteria: 14, 15, 16, 17

- [x] 2.1 Add the `DocsTest` assertion for `UPGRADE.md` ("Upgrading to 3.0 from 2.x", `atrium.audit.view`, `list-atrium-history-tool`, `ATRIUM_CORTEX_ENABLED`).
- [x] 2.2 `CHANGELOG.md` "Unreleased": "To be released as v3.0.0", Breaking, Added and Changed entries.
- [x] 2.3 Write `UPGRADE.md` "Upgrading to 3.0 from 2.x".
- [x] 2.4 `README.md` and the Boost skill: Keystone and Keen requirement, `UPGRADE.md` pointer, history permission, Keen's route/tool and the Cortex switch.
- [x] 2.5 Run `composer test` (Pint, PHPStan, type coverage, Pest); all green.
