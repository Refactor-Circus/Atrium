VERDICT: CHANGES

Standards review, round 1 (whole diff of ring-master/2026-12-03-1610-atrium-v3-nuxt-front-end-mcp-parity-dash against main).

Checked and followed: actions-events (protected handle, event pairs, perform in a transaction, concrete return types), domain-guards (field-keyed ValidationException in the new actions), configuration (banners for mcp, abilities, audiences, safe false default, boolean coercion), container-bindings (Audiences scoped, resolver bound in register), service-providers (strict === true gate, own register method), data-objects (final readonly, rules, fromValidated in requests), authorization (DashboardSharePolicy registered in config, requests ask the policy), resources (final, mixin, uuid identity, no internal ids), routes (named, bound by uuid, scopeBindings), lifecycle-events (all ten hooks for DashboardShareModel, tested), migrations (Tables names, anonymous class), models, naming, arch-tests (new Mcp rules added), test-layers.

Findings:

1. major, atrium/domains: docs/agent/standards/atrium/domains.md was not updated. It says "eleven fixed domains" and "A new domain is added to this list", but the Mcp domain is new. It also still states the default routes middleware as ['api', Authorize::class], dashboards bound as {dashboard:slug}, only the two old morph aliases, and no sharing or clone routes. Fix: add Mcp (AtriumServer, Tools, McpServiceProvider, Parity, the opt-in route and OAuth routes), update the middleware default to ['api', 'auth:api', Authorize::class], the uuid binding and share/clone routes, the atrium.dashboard_share alias, and the "eleven" count and description.

2. minor, actions-events / configuration: CreateDashboardAction, UpdateDashboardAction, SaveDashboardLayoutAction and DeleteDashboardAction still use DB::transaction(), while the new Share, UpdateShare, Unshare and Clone actions use Tables::db()->transaction(). The standard requires Tables::db() on the package connection. Create, Update and SaveLayout are touched by this diff, and Update now also deletes shares inside that transaction. Fix: use Tables::db()->transaction() in all four.

3. minor, data-objects: the MCP tools validate with Validator::validate() and then call XData::fromValidated(). The standard says untrusted input outside a request (a tool call) is built with XData::from($input), which validates against rules() and throws ValidationException. Fix: in DashboardsSharesStoreTool, DashboardsSharesUpdateTool, DashboardsCloneTool and DashboardsStoreTool, use Data::from($request->all()) (minus the dashboard/share argument keys). Keep validate() only where the rules need context (DashboardsLayoutTool, DashboardsUpdateTool).

4. nit, naming/duplication: AtriumTool::share() repeats ResolvesRouteShare::share() (uuid check, lookup among the dashboard's shares, setRelation). Consider one shared helper on the dashboard model or manager.
