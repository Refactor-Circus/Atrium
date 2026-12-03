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
