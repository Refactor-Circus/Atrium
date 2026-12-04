import { defineAtriumModule as e } from "@refactor-circus/atrium";
// test/fixtures/modules/broken/src/atrium.ts
var t = window.__atriumBootLog ??= [];
t.push("broken:declared");
var n = e({
	key: "broken",
	integration: null,
	setup() {
		throw t.push("broken:setup"), Error("The broken fixture module throws while it registers.");
	}
});
export { n as default };
