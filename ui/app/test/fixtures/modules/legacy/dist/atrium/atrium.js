import { defineAtriumModule as e } from "@refactor-circus/atrium";
import { defineComponent as t, h as n } from "vue";
// test/fixtures/modules/legacy/src/atrium.ts
var r = window.__atriumSpike ??= {};
r.legacyLoaded = !0;
var i = e({
	key: "legacy",
	integration: null,
	widgets: { "legacy.widget": t({
		name: "LegacyWidget",
		setup: () => () => n("div", { "data-testid": "legacy-widget" }, "Legacy")
	}) }
});
export { i as default };
