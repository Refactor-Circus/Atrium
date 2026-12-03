VERDICT: CHANGES

minor: an edit-share holder can set is_default on the owner dashboard. UpdateDashboardRequest and DashboardsUpdateTool authorize only update (owner or edit share) and UpdateDashboardAction writes is_default as given, so an editor flips the owner default flag. Defaults are per owner (AC 21), and DashboardManager::current() reads only the owner own default. Fix: reject is_default from a non-owner (validation or 403) in the request, the tool, or the action, and add a test.
