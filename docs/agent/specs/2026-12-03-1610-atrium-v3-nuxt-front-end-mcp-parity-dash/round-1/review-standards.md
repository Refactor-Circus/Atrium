VERDICT: CHANGES

# Standards review, round 1

Three minor findings and one nit; no decisions.

1. minor, architecture/configuration: src/Domains/Mcp/McpServiceProvider.php reads atrium.mcp.path and atrium.mcp.middleware with no hard default. With enabled === true and a partial published config, a missing path silently registers nothing and a missing middleware registers the route with none. Fix: default path to mcp/atrium and middleware to [auth:api, Authorize::class].
2. minor, atrium/domains and architecture/domain-modules: docs/agent/standards/atrium/domains.md "Top level" section does not list the new top-level code, Contracts\ResolvesAudiences and Testing\Parity. Fix: add both.
3. minor, architecture/dependencies: laravel/mcp and laravel/passport are hard requires (D-002, D-008, approved), but docs/agent/standards-feedback.md has no row for the departure from "an optional integration is never in require". Fix: add the row.
4. nit, architecture/naming: CloneDashboardRequest serves DashboardCloneController::store; the request verb should match the method (StoreDashboardCloneRequest). SaveDashboardLayoutRequest is precedent.
