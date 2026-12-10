# References

## Upstream v3 builds (worktrees, open PRs)

- Keystone 3.0: `/Users/jay/Projects/packages/Keystone--2026-12-09-1718-keystone-v3-keep-only-generic-helpers` (Keystone #21) — `UPGRADE.md`, `CHANGELOG.md` "Unreleased", `src/Support/ServiceProvider.php` (`loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)`), `src/Mcp/Server.php` (`McpHooks` tools).
- Keen 3.0: `/Users/jay/Projects/packages/Keen--2026-12-09-1728-keen-v3-own-audit-and-serve-every-packag` (Keen #15) — `UPGRADE.md` ("Steps for packages", "Steps for applications" 3: every package gets `{prefix}/history` and `list-{key}-history-tool`); README "Atrium" section (Keen's own module and manifest).
- Cortex 3.0: `/Users/jay/Projects/packages/Cortex--2026-12-09-1729-cortex-v3-pull-suite-packages-audit-thro` (Cortex #24) — `UPGRADE.md` (packages pulled from `PackageRegistry`; absent `cortex` section = on).

## Atrium files

- `composer.json` — `require.refactor-circus/keystone`, `extra.branch-alias`.
- `src/Support/ServiceProvider.php` — the `loadApiRoutesFrom()` override.
- `tests/Feature/HistoryRemovedTest.php` — imports `Keystone\Audit\Contracts\AuditTrail`, `Data\AuditEntry`, `AuditFilter`, `AuditPage`.
- `tests/Feature/ConfigTest.php` — `ConfigShape::assertFollowsSuitePattern('atrium', ...)`.
- `tests/ArchTest.php` (`atrium requires only keystone among the suite packages`), `tests/Feature/Integrations/NoPackageCodeTest.php` — Keystone-only promise.
- `tests/Feature/DocsTest.php`, `tests/Feature/ChangelogUpgradeTest.php` — doc assertions to keep green.
- `config/atrium.php` — `audit` section banner (mentions Keen showing each package's history).
- `README.md` (lines ~441, ~481, Keen row ~616), `resources/boost/skills/atrium-development/SKILL.md` (~260), `CHANGELOG.md`.
