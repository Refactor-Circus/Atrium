import { defineAtriumModule as e } from "@refactor-circus/atrium";
import { defineComponent as t, h as n } from "vue";
// test/fixtures/modules/companion/src/atrium.ts
var r = e({
	key: "companion",
	integration: null,
	widgets: { "companion.widget": t({
		name: "CompanionWidget",
		setup: () => () => n("div", { "data-testid": "companion-widget" }, "Companion")
	}) }
});
export { r as default };
