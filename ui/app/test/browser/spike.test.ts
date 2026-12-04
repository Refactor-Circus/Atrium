import { existsSync } from 'node:fs'
import { join } from 'node:path'
import { ATRIUM_SHARED_API, ATRIUM_SHARED_MODULES } from '@refactor-circus/atrium/shared'
import type { App } from 'vue'
import { afterAll, beforeAll, describe, expect, inject, it } from 'vitest'
import { openAtrium, readBuild, type AtriumPage } from './harness'

/*
 * The spike, kept as a regression test (AC 1, D-009, D-010): a module built
 * against the v2.1 SDK (shared API 2.x), committed as built, loads in the
 * Nuxt-built app, registers a route, a widget and a screen extension, and
 * runs on the app's own `vue`, `vue-router`, Pinia and SDK; a module built
 * for shared API 1.x is refused, and the modules around it still load.
 *
 * The functions passed to `page.evaluate()` run in the page: they reach the
 * app through its mount point (`#__nuxt`, Vue's `__vue_app__`), what the
 * import map gives a module through `window.__atriumShared` (the harness),
 * and what the spike module saw through `window.__atriumSpike`.
 */

interface PageWindow {
  __atriumShared: { vue: typeof import('vue'), atrium: typeof import('@refactor-circus/atrium') }
  __atriumSpike?: Record<string, Record<string, unknown> | undefined>
}

const clientDir = inject('clientDir')

describe('the Nuxt client build', () => {
  it('builds every shared specifier as an entry of its own, for shared API 2.x', () => {
    const build = readBuild(clientDir)

    expect(ATRIUM_SHARED_API).toBe('2.0')
    expect(build.shared_api).toBe(ATRIUM_SHARED_API)
    expect(Object.keys(build.imports)).toEqual([...ATRIUM_SHARED_MODULES])

    for (const file of [build.entry.script, ...build.entry.styles, ...Object.values(build.imports)]) {
      expect(existsSync(join(clientDir, file)), file).toBe(true)
    }
  })
})

describe('a module built against the v2.1 SDK, in the Nuxt-built app', () => {
  let atrium: AtriumPage

  beforeAll(async () => {
    atrium = await openAtrium(clientDir, { modules: ['spike', 'legacy', 'companion'] })
  })

  afterAll(async () => {
    await atrium?.close()
  })

  it('refuses the module built for shared API 1.x, and loads the others', async () => {
    expect(atrium.loaded).toEqual(['spike', 'companion'])
    expect(atrium.refused).toEqual(['legacy'])

    const state = await atrium.page.evaluate(() => {
      const { atrium: sdk } = (window as unknown as PageWindow).__atriumShared
      const probe = (window as unknown as PageWindow).__atriumSpike ?? {}

      return {
        installed: [...sdk.installedAtriumModules().keys()],
        legacyLoaded: (probe.legacyLoaded as unknown) === true,
        widgets: [...sdk.useAtrium().widgets.keys()]
      }
    })

    expect(state).toEqual({ installed: ['spike', 'companion'], legacyLoaded: false, widgets: ['spike.widget', 'companion.widget'] })
    expect(atrium.errors).toEqual([])
  })

  it('registers its route, widget and screen extension in the app', async () => {
    const registered = await atrium.page.evaluate(() => {
      const { atrium: sdk } = (window as unknown as PageWindow).__atriumShared
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__
      const router = app.config.globalProperties.$router
      const components = (window as unknown as PageWindow).__atriumSpike!.components!
      const registry = sdk.useAtrium()
      const same = (theirs: unknown, ours: unknown): boolean => typeof ours === 'object' && ours !== null && theirs === ours

      return {
        route: router.hasRoute('spike'),
        routeComponent: same(router.getRoutes().find(route => route.name === 'spike')?.components?.default, components.page),
        widget: same(registry.widgets.get('spike.widget'), components.widget),
        extension: same(registry.extensions.get('spike.tab'), components.extension)
      }
    })

    expect(registered).toEqual({ route: true, routeComponent: true, widget: true, extension: true })
  })

  it('renders its page on the app\'s vue, router, Pinia and SDK', async () => {
    await atrium.page.evaluate(async () => {
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__

      await app.config.globalProperties.$router.push({ name: 'spike' })
    })
    await atrium.page.getByTestId('spike-page').waitFor()

    const shared = await atrium.page.evaluate(() => {
      const { vue } = (window as unknown as PageWindow).__atriumShared
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__
      const globals = app.config.globalProperties as unknown as { $router: unknown, $pinia: { _s: Map<string, unknown> } }
      const probe = (window as unknown as PageWindow).__atriumSpike!
      const page = probe.page!
      const setup = probe.setup!
      // The same object, and an object at all (two missing values are not "shared").
      const same = (theirs: unknown, ours: unknown): boolean => typeof ours === 'object' && ours !== null && theirs === ours

      return {
        vue: same(probe.Vue, vue),
        app: same(page.app, app),
        router: same(page.router, globals.$router),
        setupApp: same(setup.app, app),
        setupRouter: same(setup.router, globals.$router),
        pinia: same(page.pinia, globals.$pinia),
        store: same(page.store, globals.$pinia._s.get('spike')),
        shellStore: same(page.shellStore, globals.$pinia._s.get('atrium-shell')),
        atriumApp: same(page.atriumApp, app),
        path: window.location.pathname
      }
    })

    expect(shared).toEqual({
      vue: true,
      app: true,
      router: true,
      setupApp: true,
      setupRouter: true,
      pinia: true,
      store: true,
      shellStore: true,
      atriumApp: true,
      path: '/atrium/spike'
    })
    expect(atrium.errors).toEqual([])
  })

  it('loads every file from the asset route Nuxt\'s runtime config names', () => {
    expect(atrium.failures).toEqual([])
  })
})

describe('a deep link under the client path', () => {
  let atrium: AtriumPage

  beforeAll(async () => {
    atrium = await openAtrium(clientDir, { clientPath: '/admin/console', modules: ['spike'], path: '/spike' })
  })

  afterAll(async () => {
    await atrium?.close()
  })

  it('opens the module\'s page, with baseURL and cdnURL read at runtime from window.__NUXT__', async () => {
    await atrium.page.getByTestId('spike-page').waitFor()

    const runtime = await atrium.page.evaluate(() => {
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__
      const nuxt = app.config.globalProperties.$nuxt as { $config: { app: { baseURL: string, cdnURL: string } } }

      return {
        route: app.config.globalProperties.$router.currentRoute.value.name,
        baseURL: nuxt.$config.app.baseURL,
        cdnURL: nuxt.$config.app.cdnURL,
        scripts: performance.getEntriesByType('resource').map(entry => new URL(entry.name).pathname).filter(path => path.endsWith('.js'))
      }
    })

    expect(runtime.route).toBe('spike')
    expect(runtime.baseURL).toBe('/admin/console/')
    expect(runtime.cdnURL).toBe(atrium.assetsPath)
    expect(runtime.scripts.length).toBeGreaterThan(0)
    expect(runtime.scripts.filter(path => !path.startsWith('/vendor/atrium/'))).toEqual([])
    expect(atrium.failures).toEqual([])
    expect(atrium.errors).toEqual([])
  })
})
