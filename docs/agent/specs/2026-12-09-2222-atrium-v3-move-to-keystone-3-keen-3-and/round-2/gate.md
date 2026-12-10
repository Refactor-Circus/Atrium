VERDICT: PASS

# Gate, round 2

- `composer test`: phpstan passed (0 errors), pint passed, type coverage 100%, Pest 2012 tests (2011 passed, 1 skipped, 8263 assertions).
- `composer lint:check`: pint passed.
- `composer exec ringside check`: "ringside: check passed."
- AC 5 grep: no matches (the only output is ugrep's warning that `routes/` does not exist).

## Acceptance criteria

1. `composer.json` requires keystone/keen `^3.0`, no cortex; `tests/ArchTest.php` ("atrium requires only keystone and keen among the suite packages"), `tests/Feature/Integrations/NoPackageCodeTest.php`.
2. `composer.json` `extra.branch-alias.dev-main` = `3.0.x-dev`.
3. `src/Support/ServiceProvider.php` signature `(string|Closure $routes, ?Package $package = null)`, passes `$package`; ConfiguredPathTest/RoutesApiTest/AuthApiTest pass. Their route selection moved to `Parity::owns()` under D-004.
4. `tests/Feature/HistoryRemovedTest.php`.
5. Grep returns nothing.
6. `config/atrium.php` audit banner; `tests/Feature/ConfigTest.php`.
7. No `ui/`, `dist/` or `openapi.json` paths in the diff.
8. `config/atrium.php` `cortex` section; `tests/Feature/ConfigTest.php`.
9. `src/Support/Authorization/AtriumAbilities.php`; `tests/Feature/PermissionsTest.php`.
10. `src/AtriumServiceProvider.php` + `src/Support/Authorization/AtriumHistory.php`; `tests/Feature/HistoryPermissionTest.php`.
11. `tests/ArchTest.php`, `tests/Feature/Integrations/NoPackageCodeTest.php`.
12. Under D-004: `src/Testing/Parity.php` (`owns()`), `workbench/app/OpenApi/AtriumOpenApi.php`; `tests/Feature/Mcp/ParityTest.php`, `RoutesApiTest::test_keens_history_route_sits_in_the_group_but_is_not_atriums`.
13. `tests/TestCase.php`, `tests/Feature/Api/DashboardApiTest.php`, `tests/Feature/Dashboard/SharingMigrationTest.php`.
14. `CHANGELOG.md`.
15. `UPGRADE.md`; `tests/Feature/DocsTest.php`.
16. `README.md`, `resources/boost/skills/atrium-development/SKILL.md`; `tests/Feature/DocsTest.php`.
17. `composer test` passed.
