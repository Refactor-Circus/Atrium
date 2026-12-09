import { atriumUiConfig } from '../../sdk/vite/ui-config.mjs'

/*
 * Atrium's Nuxt UI theme, the compact "command deck" (v2 D-077, D-078,
 * D-091): the same slot classes and variants the v2 build compiled in, so
 * the look does not change. Every module's components are Atrium's (shared
 * as `@refactor-circus/atrium/ui`), so this is the one theme of the page.
 */
export default defineAppConfig({
  ui: atriumUiConfig
})
