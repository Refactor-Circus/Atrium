VERDICT: CHANGES

## Gate results

- `composer test`: FAILED. PHPStan passed, Pint passed, type coverage 100%, Pest failed: 2012 tests, 1899 passed, 110 failed.
- `composer lint:check`: passed.
- `composer exec ringside check`: passed.

## Blocker: 110 Pest failures

Keen's provider is now loaded in the base TestCase (D-003). Keen registers a `keen` integration with Atrium's integrations registry, in the keys, labels (`Audit log`, `History`), navigation and hooks.

Many integration tests still assert an exact registry, and they now see `keen` as well. Examples:

- `tests/Feature/Integrations/RegistrationTest.php`: expects `['cortex','roster']`, gets `['cortex','keen','roster']`. It also fails the "registers nothing at boot" and "once" cases.
- `ApiBaseTest`: "does not register while the package routes are off" expects `[]`, gets `keen`.
- `CortexIntegrationTest`: "registers nothing while Cortex is not installed" expects `[]`, gets `keen`.
- `GuardianIntegrationTest`: "registers without Roster installed" expects `['guardian']`, gets `['guardian','keen']`. "Registers nothing while guardian routes enabled is false" fails the same way.

A run limited to `tests/Feature/Integrations` gave 80 failures out of 378. The other 30 failures are in other files and were not itemised.

Fix: make those tests ignore or exclude Keen's own registration, or stop Keen's integration registering in the test harness. Do not add `class_exists()` guards (AC 13).

## Acceptance criteria

Criteria 1-16 are not shown proven while the suite is red. 17 fails. The mapping below lists the test or code expected to cover each criterion.

1. `composer.json`, ArchTest "atrium requires only keystone and keen among the suite packages", and `NoPackageCodeTest`.
2. `composer.json` `extra.branch-alias`.
3. `src/Support/ServiceProvider.php`, plus `ConfiguredPathTest`, `RoutesApiTest` and `AuthApiTest`.
4. `tests/Feature/HistoryRemovedTest.php`.
5. The grep command was not run.
6. `config/atrium.php` audit banner.
7. No `ui/`, `dist/` or `openapi.json` in the changed files, so this is satisfied by the diff.
8. `config/atrium.php` cortex section, `ConfigTest`.
9. `AtriumAbilities`, `PermissionsTest`.
10. `AtriumServiceProvider::boot()`, `src/Support/Authorization/AtriumHistory.php`, `tests/Feature/HistoryPermissionTest.php`.
11. `ArchTest`, `NoPackageCodeTest`.
12. `src/Testing/Parity.php`, `tests/Feature/Mcp/ParityTest.php`, `workbench/app/OpenApi/AtriumOpenApi.php`. D-004 supersedes the exclusion wording.
13. `tests/TestCase.php`, `DashboardApiTest`, `SharingMigrationTest`.
14. `CHANGELOG.md`.
15. `UPGRADE.md`, `tests/Feature/DocsTest.php`.
16. `README.md`, `resources/boost/skills/atrium-development/SKILL.md`.
17. FAILED (see above).
