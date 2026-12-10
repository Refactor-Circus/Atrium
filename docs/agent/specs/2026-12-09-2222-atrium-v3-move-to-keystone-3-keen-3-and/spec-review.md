# Spec review

Fallback mode: one reviewer, three lenses in turn.

## Round 1

### Scope

- Kept the job to the Keystone 3 move: no Keen/Cortex requirement, no config keys, no front-end rebuild. Moved "add a `cortex` section" to Out of scope and raised it as a user question (it changes what agents can reach).
- AC 7 added: states that `ui/`, `dist/`, `ATRIUM_SHARED_API` and `API_VERSION` stay, so the build does not drift into a front-end release.

### Risk

- Found the one compile break the grep misses: Atrium's `loadApiRoutesFrom()` override is narrower than Keystone 3's; added AC 3 and its Design note.
- AC 8 now records the `routes.middleware` fallback as Breaking for Atrium specifically: a non-list value loses `Authorize`, not just the guard.
- AC 6/9 tell hosts to keep `Authorize` in `atrium.routes.middleware`, since Keen 3's history route for Atrium runs behind it.

### Testability

- AC 5: the grep excluded false hits (the `registerCortex()` test helper in `CortexIntegrationTest`, `'HistoryController'` strings in doc assertions) by matching `->registerCortex(` and `HistoryController::`.
- AC 3: names the existing route tests that prove the group did not change.
- AC 9: adds a `DocsTest` assertion so the UPGRADE guide is checked, not only read.

No open questions were written to the spec; the one user decision is in the report.
