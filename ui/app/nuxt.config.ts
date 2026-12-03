import { writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { ATRIUM_SHARED_API, ATRIUM_SHARED_MODULES } from '@refactor-circus/atrium/shared'
import type { Plugin } from 'vite'

/*
 * Atrium's front end, on Nuxt 4 (v3): a client-only app served by the one
 * Blade page, which writes Nuxt's runtime config (`window.__NUXT__`) per
 * request. Every shared specifier (D-082) is an entry of the client build of
 * its own, so the page's import map points modules at the very instances
 * the app runs on.
 */

/** Each shared specifier, and the entry that re-exports it. */
const shared: Record<string, string> = {
  'vue': 'src/shared/vue.ts',
  'vue-router': 'src/shared/vue-router.ts',
  'pinia': 'src/shared/pinia.ts',
  'vue-i18n': 'src/shared/vue-i18n.ts',
  '@vueuse/core': 'src/shared/vueuse-core.ts',
  'openapi-fetch': 'src/shared/openapi-fetch.ts',
  '@refactor-circus/atrium': 'src/shared/atrium.ts',
  '@refactor-circus/atrium/ui': 'src/shared/atrium-ui.ts'
}

if (ATRIUM_SHARED_MODULES.join() !== Object.keys(shared).join()) {
  throw new Error(`[atrium] The shared entries (${Object.keys(shared).join(', ')}) differ from the SDK's shared specifiers (${ATRIUM_SHARED_MODULES.join(', ')}).`)
}

const root = fileURLToPath(new URL('.', import.meta.url))
const sources = Object.fromEntries(Object.entries(shared).map(([specifier, source]) => [join(root, source), specifier]))

/**
 * Writes `build.json` beside the client build: the app's entry (script and
 * styles) and the file of every shared specifier, for the page's import map.
 */
function atriumPageManifest(): Plugin {
  return {
    name: 'atrium:page-manifest',
    apply: 'build',
    writeBundle(options, bundle) {
      let script: string | null = null
      const styles = new Set<string>()
      const imports: Record<string, string> = {}

      for (const chunk of Object.values(bundle)) {
        if (chunk.type !== 'chunk' || !chunk.isEntry) {
          continue
        }

        const specifier = chunk.facadeModuleId ? sources[chunk.facadeModuleId] : undefined

        if (specifier === undefined) {
          script = chunk.fileName
        } else {
          imports[specifier] = chunk.fileName
        }

        // The app's stylesheet, and those of the shared entries (a component's
        // scoped styles), which a module may render without the app having.
        for (const css of chunk.viteMetadata?.importedCss ?? []) {
          styles.add(css)
        }
      }

      if (script === null || Object.keys(imports).length !== ATRIUM_SHARED_MODULES.length) {
        throw new Error('[atrium] The client build is missing Nuxt\'s entry or a shared entry.')
      }

      const info = {
        key: 'atrium',
        shared_api: ATRIUM_SHARED_API,
        entry: { script, styles: [...styles].sort() },
        imports: Object.fromEntries(ATRIUM_SHARED_MODULES.map(specifier => [specifier, imports[specifier]]))
      }

      writeFileSync(join(options.dir!, 'build.json'), `${JSON.stringify(info, null, 2)}\n`)
    }
  }
}

export default defineNuxtConfig({
  compatibilityDate: '2026-12-03',
  ssr: false,
  modules: ['@nuxt/ui', '@pinia/nuxt'],
  css: ['~~/src/assets/atrium.css'],
  devtools: { enabled: false },
  telemetry: false,
  // The page sets each per request in `window.__NUXT__.config.app`: the
  // client path as `baseURL`, the asset route as `cdnURL`. Chunk URLs are
  // `{cdnURL || baseURL}` + `_nuxt/{file}`, resolved at runtime.
  app: {
    baseURL: '/',
    buildAssetsDir: '/_nuxt/',
    cdnURL: ''
  },
  ui: {
    fonts: false
  },
  experimental: {
    // No Nitro serves the app: no build manifest to fetch, and chunks import
    // the entry by its file (an `#entry` specifier would need the page's
    // import map to carry it).
    appManifest: false,
    entryImportMap: false
  },
  hooks: {
    'vite:extendConfig'(config, { isClient }) {
      if (!isClient) {
        return
      }

      const build = (config.build ??= {})
      const rollup = (build.rollupOptions ??= {})
      const input = rollup.input

      if (input === undefined || typeof input === 'string' || Array.isArray(input)) {
        throw new Error('[atrium] Nuxt\'s client build has no named entry to add the shared entries beside.')
      }

      rollup.input = {
        ...input,
        ...Object.fromEntries(Object.entries(shared).map(([specifier, source]) => [`shared/${specifier.replace(/[@/]/g, '-').replace(/^-/, '')}`, join(root, source)]))
      }
      rollup.preserveEntrySignatures = 'exports-only'

      // One copy of each shared library, whichever package imports it.
      const resolve = (config.resolve ??= {})

      resolve.dedupe = [...new Set([...(resolve.dedupe ?? []), 'vue', 'vue-router', 'pinia', 'vue-i18n', '@vueuse/core', '@unhead/vue', 'openapi-fetch', '@nuxt/ui'])]

      const plugins = (config.plugins ??= [])

      plugins.push(atriumPageManifest())
    }
  }
})
