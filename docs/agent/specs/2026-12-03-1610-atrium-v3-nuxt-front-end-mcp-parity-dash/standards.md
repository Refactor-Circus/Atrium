# Standards for Atrium v3: Nuxt front end, MCP parity, dashboard sharing

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | New ShareDashboardAction, UnshareDashboardAction, CloneDashboardAction with event pairs |
| actions/domain-guards | vendor/refactor-circus/standards/standards/actions/domain-guards.md | refactor-circus/standards@dev-main | Field-keyed guards: unknown audience, self-share, global ability, widget settings |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | New atrium.mcp, atrium.audiences, atrium.abilities sections and tables.dashboard_shares |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | ResolvesAudiences contract bound in register(); scoped Audiences memo |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | laravel/mcp placement; sharing never imports integrations |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | Shares in Dashboard domain; new Mcp domain |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | DashboardShareModel, ShareDashboardAction, {Route}Tool naming |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | MCP route registered from config with strict === true |
| atrium/components | docs/agent/standards/atrium/components.md | local | Stale (Blade era); recorded in standards-feedback, not followed |
| atrium/domains | docs/agent/standards/atrium/domains.md | local | Domain list gains Mcp; morph alias for DashboardShareModel |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | ShareDashboardData, CloneDashboardData, settings in WidgetPlacementData |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Share/unshare/clone/global through DashboardPolicy and Gate; MCP asks the same |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | DashboardShareResource; DashboardResource drops is_shared, gains is_global and permission; schema() reused as MCP outputSchema |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | New atrium.dashboards.clone and atrium.dashboards.shares.* routes |
| models/lifecycle-events | vendor/refactor-circus/standards/standards/models/lifecycle-events.md | refactor-circus/standards@dev-main | DashboardShareModel fires {Entity}{Hook}Events |
| models/migrations | vendor/refactor-circus/standards/standards/models/migrations.md | refactor-circus/standards@dev-main | v3 migration: shares table, is_global, delete is_shared rows, drop column |
| models/models | vendor/refactor-circus/standards/standards/models/models.md | refactor-circus/standards@dev-main | DashboardShareModel with configurable table and audience morph |
| models/stored-identifiers | vendor/refactor-circus/standards/standards/models/stored-identifiers.md | refactor-circus/standards@dev-main | Shares by uuid, dashboards by slug, audiences by morph alias + key |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | ArchTest rules for tools and the one-view rule |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Behaviour at the action; HTTP/MCP wiring; parity test; Vitest for Nuxt |
