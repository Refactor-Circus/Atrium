VERDICT: PASS

Gate results:
- composer test: passed (phpstan 0 errors, pint passed, pest 1954 tests, 1953 passed, 1 skipped, type coverage 100%).
- composer lint:check: passed.
- composer exec ringside check: passed.

Criteria are mapped at file level (test files by name in the diff). Per-test names were not individually verified.

1 ui/app/test/browser/spike.test.ts, fixtures modules/spike and legacy
2 ui/app/nuxt.config.ts; ui/app/vite.config.ts and src/main.ts removed
3 tests/Feature/Frontend/BuildManifestTest.php, tests/Fixtures/v2-entry/exports.json
4 tests/Feature/Frontend/AppPageTest.php, resources/views/app.blade.php, tests/ArchTest.php
5 tests/Feature/Frontend/PlugAndPlayTest.php
6 ui/app/test/browser/boot.test.ts
7 tests/Feature/Frontend/PageTest.php, ui/app/test/browser/shell.test.ts
8 tests/Feature/Frontend/BuildFreshnessTest.php, ui/scripts/dist.mjs, tests/Fixtures/v2-entry/baseline.json
9 tests/Feature/ConfigTest.php, tests/Feature/Mcp/McpServerRouteTest.php
10 tests/Feature/Mcp/ParityTest.php, src/Testing/Parity.php
11 tests/Feature/Mcp/*ToolsTest.php
12 tests/Feature/Mcp/ToolAnnotationsTest.php
13 tests/Feature/OpenApiTest.php, tests/Feature/DocsTest.php
14 tests/Feature/Dashboard/SharingMigrationTest.php, tests/Feature/Modes/RenamedTables
15 tests/Feature/NoIsSharedTest.php
16 tests/Feature/Dashboard/AudiencesTest.php
17 tests/Feature/Dashboard/VisibilityTest.php
18 tests/Feature/Dashboard/GlobalDashboardTest.php
19 tests/Feature/Api/DashboardShareApiTest.php, tests/Feature/Dashboard/ShareActionsTest.php
20 tests/Feature/Dashboard/DashboardPayloadTest.php
21 tests/Feature/Dashboard/DefaultDashboardTest.php
22 tests/Feature/EventsTest.php, tests/Feature/Dashboard/ShareModelTest.php
23 tests/Feature/Api/DashboardCloneApiTest.php, tests/Feature/Dashboard/CloneActionTest.php
24, 25 tests/Feature/Widgets/WidgetSettingsTest.php, tests/Feature/Api/WidgetSettingsApiTest.php
26 ui/sdk/test/sharing.test.ts, ui/sdk/test/widget-settings.test.ts
27 tests/Feature/ChangelogUpgradeTest.php
28 composer test passes; docs/agent/standards-feedback.md changed. composer test:ui was not part of this gate and was not run.
