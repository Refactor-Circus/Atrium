import { atriumApp as e, defineAtriumModule as t, useAtrium as n, useAtriumShellStore as r } from "@refactor-circus/atrium";
import { defineStore as i, getActivePinia as a } from "pinia";
import * as o from "vue";
import { useRouter as s } from "vue-router";
// test/fixtures/modules/spike/src/atrium.ts
var c = window.__atriumSpike ??= {};
c.Vue = o;
var l = i("spike", { state: () => ({ visits: 0 }) }), u = o.defineComponent({
	name: "SpikePage",
	setup() {
		let t = l();
		return t.visits++, c.page = {
			app: o.getCurrentInstance()?.appContext.app ?? null,
			router: s(),
			pinia: a() ?? null,
			store: t,
			shellStore: r(),
			atriumApp: e(),
			registry: n()
		}, () => o.h("div", { "data-testid": "spike-page" }, `Spike page, visit ${t.visits}`);
	}
}), d = o.defineComponent({
	name: "SpikeWidget",
	setup: () => () => o.h("div", { "data-testid": "spike-widget" }, "Spike widget")
}), f = o.defineComponent({
	name: "SpikeTab",
	setup: () => () => o.h("div", { "data-testid": "spike-tab" }, "Spike tab")
});
c.components = {
	page: u,
	widget: d,
	extension: f
};
var p = t({
	key: "spike",
	integration: null,
	routes: [{
		path: "/spike",
		name: "spike",
		component: u
	}],
	widgets: { "spike.widget": d },
	extensions: { "spike.tab": f },
	setup({ app: e, router: t }) {
		c.setup = {
			app: e,
			router: t
		};
	}
});
export { p as default };
