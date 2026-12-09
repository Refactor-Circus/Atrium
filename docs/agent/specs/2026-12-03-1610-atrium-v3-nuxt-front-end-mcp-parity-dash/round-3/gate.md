VERDICT: PASS

# Gate, round 3

- `composer test`: PHPStan 0 errors, Pint passed, Pest 1955 passed / 1 skipped (7949 assertions), type coverage 100.0%.
- `composer lint:check`: Pint passed.
- `composer exec ringside check`: passed.

`composer test:ui` is not part of this gate and was not run here (AC 1, 6, 8 and 26 browser/Vitest proofs live under `ui/`).

## Acceptance criteria to proof

1. ui/app/test/browser/spike.test.ts; fixtures ui/app/test/fixtures/modules/{spike,legacy}
2. ui/app/nuxt.config.ts; vite.config.ts and src/main.ts removed
3. tests/Feature/Frontend/BuildManifestTest.php; tests/Fixtures/v2-entry/exports.json
4. tests/Feature/Frontend/PageTest.php, AppPageTest.php; tests/ArchTest.php
5. tests/Feature/Frontend/PlugAndPlayTest.php
6. ui/app/test/browser/boot.test.ts
7. ui/app/test/browser/shell.test.ts; PageTest.php deep link; spike legacy refusal
8. tests/Feature/Frontend/BuildFreshnessTest.php; ui/scripts/dist.mjs; tests/Fixtures/v2-entry/baseline.json
9. tests/Feature/ConfigTest.php; tests/Feature/Mcp/McpServerRouteTest.php
10. tests/Feature/Mcp/ParityTest.php; src/Testing/Parity.php
11. tests/Feature/Mcp/{Dashboard,Share,Widget,Settings,Search,Navigation,Integration}ToolsTest.php
12. tests/Feature/Mcp/ToolAnnotationsTest.php
13. tests/Feature/OpenApiTest.php; tests/Feature/DocsTest.php
14. tests/Feature/Dashboard/SharingMigrationTest.php; tests/Modes/RenamedTables/RenamedTablesTest.php
15. tests/Feature/NoIsSharedTest.php
16. tests/Feature/Dashboard/AudiencesTest.php
17. tests/Feature/Dashboard/VisibilityTest.php; tests/Feature/PolicyTest.php
18. tests/Feature/Dashboard/GlobalDashboardTest.php
19. tests/Feature/Api/DashboardShareApiTest.php; tests/Feature/Dashboard/ShareActionsTest.php
20. tests/Feature/Dashboard/DashboardPayloadTest.php
21. tests/Feature/Dashboard/DefaultDashboardTest.php
22. tests/Feature/EventsTest.php; tests/Feature/Dashboard/ShareModelTest.php
23. tests/Feature/Api/DashboardCloneApiTest.php; tests/Feature/Dashboard/CloneActionTest.php
24. tests/Feature/Widgets/WidgetSettingsTest.php; tests/Feature/Api/WidgetApiTest.php
25. tests/Feature/Api/WidgetSettingsApiTest.php
26. ui/sdk/test/sharing.test.ts; ui/sdk/test/widget-settings.test.ts
27. tests/Feature/ChangelogUpgradeTest.php
28. Gate above; docs/agent/standards-feedback.md
