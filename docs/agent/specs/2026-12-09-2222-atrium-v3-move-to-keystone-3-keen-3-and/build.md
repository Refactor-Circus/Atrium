# Build: Atrium v3: move to Keystone 3, Keen 3 and Cortex 3

## Group 1 (salvaged)

**Found.** No `index.lock` and no merge or rebase in progress. The first build agent left all of the group's work uncommitted: every listed file was modified, and `src/Support/Authorization/AtriumHistory.php` and `tests/Feature/HistoryPermissionTest.php` were new and untracked. I checked it against the spec:

- `composer.json`: keystone `^3.0`, keen `^3.0`, a Keen VCS repository, branch alias `3.0.x-dev`. Cortex is in neither `require` nor `require-dev`. `composer.lock` is not tracked.
- `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)` passes `$package` to the parent inside the `ForceJsonResponse` group.
- `AtriumAbilities::AUDIT_VIEW` (`atrium.audit.view`) has a description and is granted to `admin`. `AtriumHistory::allows()` refuses a guest. For the whole history it asks the bound `Permissions`, then the Gate, which is the same check as `Policy::managesGlobal()`, and it lets every signed-in user through while `Authorization::enabled()` is off. For a model it asks `view`, and for a class-string `viewAny`. `AtriumServiceProvider::boot()` is the only `src/` file that names Keen.
- `config/atrium.php`: the `audit` banner was rewritten. A new `cortex` section after `audit` names the dashboard-writing tools in its banner.
- `Parity::EXCLUDED` and `AtriumOpenApi::documents()` both exclude `atrium.history.index`. The OpenAPI document reads `Parity::EXCLUDED`.
- Tests: `TestCase` loads `KeenServiceProvider`. The counting tests in `DashboardApiTest` and `SharingMigrationTest` turn `atrium.audit.enabled` off. `HistoryRemovedTest` no longer imports `Keystone\Audit`. `PermissionsTest`, `ConfigTest`, `NoPackageCodeTest` and the ArchTest were updated, and `HistoryPermissionTest` covers AC 10 through `atrium.history.index`.

**Changed during salvage.**

- `tests/ArchTest.php`: `->ignoring(AtriumServiceProvider::class)` had exempted the provider from every suite namespace. I split the rule: the provider stays barred from the other suite packages, and only the new Keen rule ignores it (AC 11).
- `tests/Feature/HistoryPermissionTest.php`: added a missing blank line between two tests.

**Checked.** The AC 5 grep prints nothing. `routes/` does not exist, and `UPGRADE.md` is group 2's. `openapi.json`, `ui/` and `dist/` are unchanged.

**Committed.** The group's 17 listed paths, plus `tasks.md` and this note. Tasks 1.1 to 1.6 are ticked.

**Left.**

- 1.7, running `vendor/bin/pest`: this salvage was told not to run the suite, so the gate runs it.
- Three test files outside the group's list hold uncommitted edits from the first agent: `tests/Feature/Api/AuthApiTest.php`, `tests/Feature/Api/RoutesApiTest.php` and `tests/Feature/Mcp/ParityTest.php`. They let Keen's `atrium.history.index` route through the "every `atrium.*` route is Atrium's" checks, and `ParityTest` asserts the new `Parity::EXCLUDED`. I did not commit them because they are outside the group's paths. From reading the code (not run), without them `RoutesApiTest` and `ParityTest` would fail, and `AuthApiTest` likely too, now that Keen is loaded. They need committing with this group, or an explicit owner.
