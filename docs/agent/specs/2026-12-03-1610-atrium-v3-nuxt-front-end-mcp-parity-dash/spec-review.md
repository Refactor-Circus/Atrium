# Spec review

## Round 1

Revised `spec.md` for the non-architectural findings. Anything an open question depends on was left as written.

### Changed

- AC 1: one required proof (a fixture module built at v2.0.0, committed); workbench module optional; named runner; pinia and vue identity assertions; test stays in `composer test:ui`. Why: make the gate reproducible.
- AC 3: added the `build.json` test (specifier keys, files exist, exports against a snapshot). Why: make "exports preserved" an assertion.
- AC 6: named the browser-layer test, reporting channel (`console.error` plus boot-state flag), and that other modules still load.
- AC 7: reworded to what is checked; added the deep-link feature test.
- AC 8: defined the dist comparison (temp rebuild, recursive diff, deterministic build), hash check, required CI status.
- AC 10: Parity return type, config enabled in test, constant exclusions, negative test.
- AC 11: non-resource routes return their payload array as structured content, with no `outputSchema`.
- AC 12: default tool carries ReadOnly and Idempotent; unlisted tools carry none; reflection test table.
- AC 13, 27: OpenApiTest fails on stale file; docs tests for README and CHANGELOG.
- AC 14: step order, explicit placement delete, deleted count output, migration location, `(audience_type, audience_id)` index, string `audience_id`, share cleanup on audience delete.
- AC 15: grep list extended to `ui/app` and `README.md`; dropped "the tests" claim.
- AC 16: observable scoped-memo tests; clear exception for a non-Eloquent provider.
- AC 17: widget resolution and integration guard run as the viewing actor.
- AC 19: named 422 keys, 201 versus 200 upsert, `permission` 422; enumeration channel accepted.
- AC 21: full ordering (`sort`, `name`, `id`) and a table-driven test.
- AC 23: name truncation, rollback test, global-clone test.
- AC 26: named data-testids and Vitest cases; i18n through `atriumI18n()`.
- Out of scope: added MCP resources/prompts, OAuth, SDK sharing APIs, share-permission edit UI, owner notification; reworded the garbled bullet.
- Risks: noted MySQL DDL non-transactionality and prominent backup step.

### Left alone (tied to open questions)

- `is_global` writability and toggling; owner-null non-shared rows; slug uniqueness and clone slug rule; `ATRIUM_SHARED_API` bump and suite grep.
- Where settings defaults apply, and layout-save validation of unchanged placements; widget catalogue settings metadata.
- `audience_label` convention.
- MCP error mapping, default guard, middleware and throttle; `laravel/mcp` require versus optional (the "Alternatively" risk line stays).
- Bundle-size budget and spike result recording.

## Round 1 (revision for findings 1 to 12)

Revised `spec.md` so the body matches decisions D-001 to D-013 instead of relying on the Addendum. The open question (whether a `shares.store` upsert overwrites the stored `label`) was left unresolved: AC 19 still says store upserts "the permission" and does not state label behaviour.

### Changed

- Goal, AC 7, Out of scope (D-009): `ATRIUM_SHARED_API` is 2.0 and a 1.x module is refused, with a test. Suite modules are "rebuilt against the v3 SDK". Why: the body contradicted D-009.
- AC 1: the fixture is built against the v3 SDK; added a second case where a 1.x fixture is refused and the other modules still load. AC 3 snapshot kept (eight specifiers unchanged).
- AC 8: added the browser-level spike test (D-010) and the entry-JS size gate (D-013): baseline is the v2.0.0 `dist/` entry JS committed as a fixture with its byte size, gzip comparison, fail above 1.5x. The Risks bullet now points at the gate.
- AC 4, 5, 9, Config, Out of scope (D-008): `laravel/passport` in `require`; MCP middleware `['auth:api', Authorize::class]`; `Mcp::oauthRoutes()` only when `enabled === true`; `atrium.routes.middleware` default `['auth:api']`; `CreateFreshApiToken` on `atrium.app`; Testbench fixture sets up Passport keys and a `HasApiTokens` user; Passport exclusion removed from Out of scope.
- AC 14, 27, Risks (D-005): the migration deletes `is_shared = true OR owner IS NULL` rows and their placements after `is_global` is added false for all rows; count message, upgrade guide and irreversibility risk updated; test for an ownerless unshared row.
- AC 23, AC 19, MCP design, Dashboard design, AC 14, AC 28, Departures (D-006): all dashboard, clone and share routes bind `{dashboard:uuid}`; `AtriumTool` uses uuid lookup; resource, Data, SDK, Nuxt routes and openapi use `uuid`. Settled slug: dropped in the migration (re-added nullable in `down()`), "new slug" clause removed. Departure recorded in Departures and AC 28.
- Spec-wide labels: v2 ids (D-006, D-008, D-079, D-081, D-082) now say "v2 D-xxx" in the body, and the uninstalled-widget rule is stated inline.
- AC 10, 12, 13, 14, 19, 22, 26, Design (D-003): required `label` column; `store` takes `label`; resource sends `label`; new `atrium.dashboards.shares.update` (PATCH by share uuid) with `UpdateDashboardShareAction` and `UpdateDashboardShareData`, field-keyed 422 on `label`; counted in parity, `#[IsIdempotent]`, events; share dialog gets label field and edit (`share-edit`). Risks "Audience labels" bullet deleted; "permission edit UI" out-of-scope bullet removed.
- AC 18 (D-001): `is_global` accepted by create and update Data; manage-global ability needed for any change; to-global sets owner null, deletes shares, clears `is_default` in one transaction; to-non-global sets owner to actor; share-deleted events fire; `owned` and `permission` for global dashboards defined; tests listed.
- AC 25 (D-004, D-007): stored settings are exactly as submitted, defaults merged on read only in `settingsFor`; every placement of an installed widget validated on every save; two tests added.
- AC 24 (D-012): `defaults` is a JSON object (`{}`, never `[]`); `settings` is `[{key, required}]`; in `schema()`, `openapi.json` and SDK types.
- AC 11 and `AtriumTool` design (D-011): `isError` responses with `code` in `forbidden`, `not_found`, `validation`, `conflict`, a `message`, and field-keyed `errors` for validation; each tool test asserts the code.
- Risks (D-002): the `laravel/mcp` bullet now records the hard-dependency rationale; the "Alternatively" sentence is gone.

### Not changed

- The Addendum is kept as the record of the review decisions; the body now agrees with it.
- Open question on label overwrite during upsert.

## Pass 2 follow-up

- D-014 applied to AC 19 by hand: store upserts both `permission` and `label`. No further recheck pass (max_passes 2 reached).
