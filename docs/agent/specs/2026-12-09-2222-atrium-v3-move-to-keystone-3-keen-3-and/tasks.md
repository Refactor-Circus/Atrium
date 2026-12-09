# Tasks: Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Group 1: Keystone 3 constraint and code
depends on: none
files: composer.json, src/Support/ServiceProvider.php, tests/Feature/HistoryRemovedTest.php, config/atrium.php
criteria: 1, 2, 3, 4, 5, 6, 7

- [ ] 1.1 Rewrite `tests/Feature/HistoryRemovedTest.php` without the `RefactorCircus\Keystone\Audit\*` imports and the `AuditTrail` binding, keeping every other assertion.
- [ ] 1.2 `composer.json`: `refactor-circus/keystone` `^3.0`, `extra.branch-alias.dev-main` `3.0.x-dev`; no Keen or Cortex entry.
- [ ] 1.3 `src/Support/ServiceProvider.php`: widen `loadApiRoutesFrom()` to `(string|Closure $routes, ?Package $package = null): void` and pass `$package` to the parent inside the `ForceJsonResponse` group.
- [ ] 1.4 `config/atrium.php`: update the `audit` banner (Keen 3 records Atrium's changes and serves its history route and tool; `enabled` false hides them). Leave keys unchanged.
- [ ] 1.5 Run the AC 5 grep (no output) and confirm no file under `ui/` or `dist/` changed.
- [ ] 1.6 Run `vendor/bin/pest`; all green.

## Group 2: Release docs
depends on: 1
files: CHANGELOG.md, UPGRADE.md, README.md, resources/boost/skills/atrium-development/SKILL.md, tests/Feature/DocsTest.php
criteria: 8, 9, 10, 11

- [ ] 2.1 Add the `DocsTest` assertion for `UPGRADE.md` ("Upgrading to 3.0 from 2.x", `atrium.audit.enabled`, `list-atrium-history-tool`, `atrium.cortex.enabled`).
- [ ] 2.2 `CHANGELOG.md` "Unreleased": "To be released as v3.0.0", Breaking and Changed entries.
- [ ] 2.3 Write `UPGRADE.md` "Upgrading to 3.0 from 2.x".
- [ ] 2.4 `README.md`: the "Upgrading?" line points to `UPGRADE.md`; "MCP server" and "The API" sections mention Keen 3's history route/tool and Cortex 3's offering. Boost skill: "Atrium 3" and the same notes.
- [ ] 2.5 Run `composer test` (Pint, PHPStan, type coverage, Pest); all green.
