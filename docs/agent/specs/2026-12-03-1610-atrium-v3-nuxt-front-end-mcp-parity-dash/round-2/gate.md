VERDICT: CHANGES

## Gate results
- `composer test`: passed (PHPStan 0 errors, Pint passed, Pest 1955 passed, 1 skipped, 100% type coverage).
- `composer lint:check`: passed.
- `composer exec ringside check`: FAILED. Output: "ringside: 1 problem(s) / Generated files are stale or missing. Run: vendor/bin/ringside sync". Exit code 1.

## Blocker
- Ringside generated files are stale or missing. Run `ringside sync` through composer and commit the result.

## Acceptance criteria mapping (by test file)
- AC 1, 6: ui/app/test/browser/spike.test.ts, boot.test.ts
- AC 2, 3: tests/Feature/Frontend/BuildManifestTest.php
- AC 4: tests/Feature/Frontend/AppPageTest.php, tests/ArchTest.php
- AC 5: tests/Feature/Frontend/PlugAndPlayTest.php
- AC 7: tests/Feature/Frontend/PageTest.php, ui/app/test/browser/shell.test.ts
- AC 8: tests/Feature/Frontend/BuildFreshnessTest.php, tests/Fixtures/v2-entry
- AC 9: tests/Feature/ConfigTest.php, tests/Feature/Mcp/McpServerRouteTest.php
- AC 10: tests/Feature/Mcp/ParityTest.php
- AC 11: tests/Feature/Mcp/*ToolsTest.php
- AC 12: tests/Feature/Mcp/ToolAnnotationsTest.php
- AC 13: tests/Feature/OpenApiTest.php, tests/Feature/DocsTest.php
- AC 14: tests/Feature/Dashboard/SharingMigrationTest.php, tests/Modes/RenamedTables/RenamedTablesTest.php
- AC 15: tests/Feature/NoIsSharedTest.php
- AC 16: tests/Feature/Dashboard/AudiencesTest.php
- AC 17: tests/Feature/Dashboard/VisibilityTest.php
- AC 18: tests/Feature/Dashboard/GlobalDashboardTest.php
- AC 19: tests/Feature/Api/DashboardShareApiTest.php
- AC 20: tests/Feature/Dashboard/DashboardPayloadTest.php
- AC 21: tests/Feature/Dashboard/DefaultDashboardTest.php
- AC 22: tests/Feature/EventsTest.php, tests/Feature/Dashboard/ShareModelTest.php
- AC 23: tests/Feature/Api/DashboardCloneApiTest.php, tests/Feature/Dashboard/CloneActionTest.php
- AC 24, 25: tests/Feature/Widgets/WidgetSettingsTest.php, tests/Feature/Api/WidgetSettingsApiTest.php
- AC 26: ui/sdk/test/sharing.test.ts, widget-settings.test.ts (Node gate, not run here)
- AC 27: tests/Feature/ChangelogUpgradeTest.php
- AC 28: composer test passed. Ringside check failed. `composer test:ui` was not part of this gate and was not run.
