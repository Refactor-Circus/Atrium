VERDICT: CHANGES

Findings:

1. major - Layout save by an editor who cannot use a widget deletes the owner's placement of it.
   Files: src/Domains/Dashboard/Http/Requests/SaveDashboardLayoutRequest.php, src/Domains/Mcp/Tools/DashboardsLayoutTool.php, src/Domains/Dashboard/Actions/SaveDashboardLayoutAction.php
   placements() drops submitted placements whose widget is not available to the actor, and the action deletes every existing non-orphaned placement that is not kept. With edit shares and manage-global editors, an editor lacking access to widget X wipes the owner's X placement (data loss across users). Fix: leave existing placements whose widget the actor cannot use untouched (treat them like orphaned ones in the delete step), and add a test with an edit-share viewer.

2. minor - Settings of placements the viewer may not use are disclosed.
   Files: src/Domains/Dashboard/Resources/DashboardWidgetResource.php, src/Domains/Dashboard/Services/PlacementResolver.php
   Data is nulled for an unauthorized widget but widget_key and merged settings still go to the viewer (and are copied by clone). Fix: send empty settings for placements the actor cannot use, or document that settings are not secret.

Reviewed with no finding: policies, share endpoints (owner-only, scoped to visible dashboard), is_global change authorization (HTTP and MCP), visibleTo query, MCP gate and error mapping, strict enabled check, migration order, Blade JSON escaping with nonce, CreateFreshApiToken.
