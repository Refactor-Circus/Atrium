import { readFileSync, writeFileSync } from 'node:fs'
import { join, relative, sep } from 'node:path'
import { fileURLToPath } from 'node:url'
import { ATRIUM_SHARED_API, ATRIUM_SHARED_MODULES } from '@refactor-circus/atrium/shared'
import { hashInputs, stylesheetClasses } from '@refactor-circus/atrium/vite'
import { atriumUiConfig } from '../sdk/vite/ui-config.mjs'
import tailwindColors from 'tailwindcss/colors'
import type { NuxtModule } from 'nuxt/schema'
import { addTemplate, defineNuxtModule } from 'nuxt/kit'
import type { Plugin, UserConfig } from 'vite'

/*
 * Atrium's front end, on Nuxt 4 (v2.1): a client-only app served by the one
 * Blade page, which writes Nuxt's runtime config (`window.__NUXT__`) per
 * request. Every shared specifier (v2 D-082) is an entry of the client build
 * of its own, so the page's import map points modules at the very instances
 * the app runs on.
 *
 * `nuxt build` writes the client build to `.nuxt/dist/client`, with its
 * `build.json`, and the class list of Atrium's stylesheet beside it
 * (`.nuxt/dist/core-classes.css`). `pnpm -C ui build` (ui/scripts/dist.mjs)
 * copies them to the committed `dist/` and `ui/sdk/css/core-classes.css`.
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
const ui = fileURLToPath(new URL('..', import.meta.url))
const sdk = fileURLToPath(new URL('../sdk/', import.meta.url))
const dist = fileURLToPath(new URL('../../dist', import.meta.url))
const sources = Object.fromEntries(Object.entries(shared).map(([specifier, source]) => [join(root, source), specifier]))

/**
 * What the build's hash covers (D-085), relative to `ui/`: the app's and the
 * SDK's sources, and the lockfile. Atrium's PHP suite recomputes it from
 * `build.json` to fail on a build older than its sources. The SDK's
 * `core-classes.css` is left out: the build writes it.
 */
const inputs = [
  'app/app',
  'app/src',
  'app/nuxt.config.ts',
  'app/package.json',
  'sdk/src',
  'sdk/css/module.css',
  'sdk/css/nuxt-ui-theme.css',
  'sdk/css/theme.css',
  'sdk/locales',
  'sdk/vite',
  'sdk/package.json',
  'pnpm-lock.yaml'
]

/**
 * Lists every utility class Atrium's stylesheet defines, for module builds
 * to leave out (v2 D-084): a module's stylesheet loads after Atrium's, in a
 * later layer, so a class it emitted again (`hidden`) would beat Atrium's
 * responsive one (`lg:flex`) on Atrium's own elements.
 */
function coreClasses(css: string[]): string {
  const list = [...new Set(css.flatMap(source => stylesheetClasses(source)))].sort().map(name => name.replace(/\\/g, '\\\\').replace(/"/g, '\\"')).join(' ')

  return `/*
 * Every utility class Atrium's own stylesheet defines, which a module's
 * stylesheet leaves out (module.css imports this). Written by Atrium's build
 * (ui/app/nuxt.config.ts, copied by pnpm -C ui build); do not edit.
 */
@source not inline("${list}");
`
}

const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950] as const

/**
 * Nuxt UI's colour variables (`--ui-color-primary-500`, `--ui-primary` and
 * the like) as a stylesheet, written at build time from the theme's colours
 * (`atriumUiConfig.colors` over Nuxt UI's defaults). Nuxt UI's own `colors`
 * plugin computes the same CSS in the browser from Tailwind's palette and
 * injects it as an inline <style>: that put the palette in the entry script
 * (the entry-size gate, D-013), and an inline style the page's CSP refuses.
 * The theme's colours never change at runtime, so the plugin is left out.
 */
const atriumColors: NuxtModule = defineNuxtModule({
  meta: { name: 'atrium:colors' },
  setup(_options, nuxt) {
    const ui = nuxt.options.appConfig.ui as { colors?: Record<string, string> } | undefined
    const theme: Record<string, string> = { ...ui?.colors, ...(atriumUiConfig.colors as Record<string, string> | undefined) }
    const palette = tailwindColors as unknown as Record<string, Record<number, string> | string>
    const shade = (color: string, step: number): string => {
      const scale = palette[color]

      return typeof scale === 'object' ? scale[step] ?? '' : ''
    }
    const { neutral: _neutral, ...tones } = theme
    const css = [
      '/* Nuxt UI\'s colour variables, from Atrium\'s theme (ui/app/nuxt.config.ts). */',
      '@layer base {',
      '  :root {',
      ...Object.entries(theme).flatMap(([key, color]) => SHADES.map(step => `    --ui-color-${key}-${step}: var(--color-${color === 'neutral' ? 'old-neutral' : color}-${step}, ${shade(color, step)});`)),
      '  }',
      '  :root, .light {',
      ...Object.keys(tones).map(key => `    --ui-${key}: var(--ui-color-${key}-500);`),
      '  }',
      '  .dark {',
      ...Object.keys(tones).map(key => `    --ui-${key}: var(--ui-color-${key}-400);`),
      '  }',
      '}',
      ''
    ].join('\n')

    const template = addTemplate({ filename: 'atrium-ui-colors.css', getContents: () => css, write: true })

    nuxt.options.css.push(template.dst)

    nuxt.hook('app:resolve', (app) => {
      app.plugins = app.plugins.filter(plugin => !/@nuxt[\\/]ui[\\/]dist[\\/]runtime[\\/]plugins[\\/]colors(?:\.\w+)?$/.test(plugin.src))
    })
  }
})

/**
 * Marks Nuxt's `useFetch` module free of side effects. Its one top-level
 * statement builds the composable (`createUseFetch.__nuxt_factory()`), so
 * Rollup kept it, and `ohash` with it, in the entry whenever a plugin
 * imported `#app` (as @pinia/nuxt does), though nothing calls `useFetch`.
 */
function atriumPureComposables(): Plugin {
  return {
    name: 'atrium:pure-composables',
    apply: 'build',
    transform(_code, id) {
      return /[\\/]nuxt[\\/]dist[\\/]app[\\/]composables[\\/]fetch\.js$/.test(id) ? { moduleSideEffects: false } : null
    }
  }
}

/**
 * Writes `build.json` beside the client build, in the v2 shape the Blade
 * page reads (AC 3): the build's key, shared API and sources hash, Nuxt's
 * entry (script and styles) and the file of every shared specifier, for the
 * page's import map. Then the class list of the entry's stylesheet.
 */
function atriumPageManifest(): Plugin {
  return {
    name: 'atrium:page-manifest',
    apply: 'build',
    writeBundle(options, bundle) {
      let script: string | null = null
      let classes: string[] = []
      const styles = new Set<string>()
      const imports: Record<string, string> = {}

      for (const chunk of Object.values(bundle)) {
        if (chunk.type !== 'chunk' || !chunk.isEntry) {
          continue
        }

        const specifier = chunk.facadeModuleId ? sources[chunk.facadeModuleId] : undefined
        const css = [...chunk.viteMetadata?.importedCss ?? []]

        if (specifier === undefined) {
          script = chunk.fileName
          classes = css
        } else {
          imports[specifier] = chunk.fileName
        }

        // The app's stylesheet, and those of the shared entries (a component's
        // scoped styles), which a module may render without the app having.
        css.forEach(file => styles.add(file))
      }

      if (script === null || Object.keys(imports).length !== ATRIUM_SHARED_MODULES.length) {
        throw new Error('[atrium] The client build is missing Nuxt\'s entry or a shared entry.')
      }

      const out = options.dir!
      const read = (file: string): string => readFileSync(join(out, file), 'utf8')

      const info = {
        key: 'atrium',
        shared_api: ATRIUM_SHARED_API,
        root: relative(dist, ui).split(sep).join('/'),
        inputs,
        hash: hashInputs(ui, inputs),
        entry: { script, styles: [...styles].sort() },
        imports: Object.fromEntries(ATRIUM_SHARED_MODULES.map(specifier => [specifier, imports[specifier]]))
      }

      writeFileSync(join(out, 'build.json'), `${JSON.stringify(info, null, 2)}\n`)
      writeFileSync(join(out, '..', 'core-classes.css'), coreClasses(classes.map(read)))
    }
  }
}

export default defineNuxtConfig({
  compatibilityDate: '2026-12-03',
  ssr: false,
  modules: ['@nuxt/ui', '@pinia/nuxt', atriumColors],
  // One build folder for `nuxt prepare` (the typecheck) and `nuxt build`,
  // which `ui/scripts/dist.mjs` copies the client build from.
  buildDir: '.nuxt',
  css: ['~/assets/atrium.css'],
  sourcemap: false,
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
    fonts: false,
    // The colour mode stays v2's (the Blade page's script, the SDK's
    // useColorMode() and Nuxt UI's Vue-mode colour-mode controls, all on
    // `localStorage['vueuse-color-scheme']`), not @nuxtjs/color-mode's.
    colorMode: false
  },
  icon: {
    // Inline SVG, as v2 rendered icons: no stylesheet injected at runtime,
    // which the page's CSP would refuse.
    mode: 'svg'
  },
  imports: {
    // What Nuxt UI's Vue-mode colour-mode controls (shared as
    // `@refactor-circus/atrium/ui`) read through `#imports`.
    presets: [{ from: join(sdk, 'src/runtime/colorMode.ts'), imports: ['useColorMode'] }]
  },
  experimental: {
    // No Nitro serves the app: no build manifest to fetch, and chunks import
    // the entry by its file (an `#entry` specifier would need the page's
    // import map to carry it).
    appManifest: false,
    entryImportMap: false,
    // No server renders a payload for the client to revive (`ssr: false`),
    // so devalue stays out of the entry.
    renderJsonPayloads: false,
    // v2 neither reloaded on a failed chunk nor forced a repaint between
    // pages; neither belongs in the entry.
    emitRouteChunkError: false,
    navigationRepaint: false
  },
  hooks: {
    'vite:extendConfig'(viteConfig, { isClient }) {
      if (!isClient) {
        return
      }

      // Nuxt types the config read-only; extending it in place is what this hook is for.
      const config = viteConfig as UserConfig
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

      plugins.push(atriumPureComposables(), atriumPageManifest())
    }
  }
})
