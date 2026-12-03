import { defineAtriumModule as e } from "@refactor-circus/atrium";
import { defineComponent as t, h as n } from "vue";
// test/fixtures/modules/boot/src/atrium.ts
var r = window.__atriumBootLog ??= [];
r.push("boot:declared");
function i(e, t) {
	let n = t.beforeEach.bind(t);
	t.beforeEach = (e) => (r.push("guard"), n(e)), t.afterEach((e) => {
		r.push(`navigation:${String(e.name)}${e.meta.atriumUnavailable ? ":guarded" : ""}`);
	});
	let i = e.mount.bind(e);
	e.mount = ((...e) => (r.push("mount"), i(...e)));
}
var a = t({
	name: "BootPublicPage",
	setup: () => () => n("div", { "data-testid": "boot-public-page" }, "Public page")
}), o = e({
	key: "boot",
	integration: null,
	routes: [{
		path: "/boot/public",
		name: "boot-public",
		component: a,
		meta: { atrium: { public: !0 } }
	}],
	setup({ app: e, router: t }) {
		r.push("boot:setup"), i(e, t);
	}
});
export { o as default };
