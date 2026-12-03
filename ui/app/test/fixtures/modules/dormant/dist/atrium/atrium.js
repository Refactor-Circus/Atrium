import { defineAtriumModule as e } from "@refactor-circus/atrium";
import { defineComponent as t, h as n } from "vue";
// test/fixtures/modules/dormant/src/atrium.ts
var r = window.__atriumBootLog ??= [];
r.push("dormant:declared");
var i = t({
	name: "DormantPage",
	setup: () => () => n("div", { "data-testid": "dormant-page" }, "Dormant page")
}), a = e({
	key: "dormant",
	routes: [{
		path: "/dormant/home",
		name: "dormant-home",
		component: i
	}],
	setup() {
		r.push("dormant:setup");
	}
});
export { a as default };
