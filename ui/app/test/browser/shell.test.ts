import type { App } from 'vue'
import { afterEach, describe, expect, inject, it } from 'vitest'
import { openAtrium, type AtriumPage } from './harness'

/*
 * The v2 shell, ported to Nuxt's conventions, looks and links as it did
 * (AC 7): Atrium's own route names (which screen declarations and links
 * use) are those of v2, they resolve the same paths, and the shell, the
 * dashboard, the settings and a public page render with v2's data-testids.
 */

/** v2's core routes (ui/app/src/routes.ts at v2.0.0): each name, and a path it resolves. */
const V2_ROUTES = {
  'index': ['/', {}],
  'd-slug': ['/d/overview', { slug: 'overview' }],
  'settings': ['/settings', {}],
  'settings-panel': ['/settings/demo', { panel: 'demo' }],
  'path': ['/demo/orders', { path: ['demo', 'orders'] }]
} as const

const clientDir = inject('clientDir')

let atrium: AtriumPage | undefined

afterEach(async () => {
  await atrium?.close()
  atrium = undefined
})

describe('Atrium\'s routes', () => {
  it('keeps v2\'s route names, which resolve v2\'s paths', async () => {
    atrium = await openAtrium(clientDir)

    const routes = await atrium.page.evaluate((expected) => {
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__
      const router = app.config.globalProperties.$router

      return {
        names: router.getRoutes().map(route => String(route.name)).sort(),
        paths: Object.fromEntries(Object.entries(expected).map(([name, [, params]]) => [name, router.resolve({ name, params }).path]))
      }
    }, V2_ROUTES)

    expect(routes.names).toEqual(Object.keys(V2_ROUTES).sort())
    expect(routes.paths).toEqual(Object.fromEntries(Object.entries(V2_ROUTES).map(([name, [path]]) => [name, path])))
  })

  it('adds a module\'s routes under the names the module gives them', async () => {
    atrium = await openAtrium(clientDir, { modules: ['spike'] })

    const names = await atrium.page.evaluate(() => {
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: App }).__vue_app__

      return app.config.globalProperties.$router.getRoutes().map(route => String(route.name)).sort()
    })

    expect(names).toEqual([...Object.keys(V2_ROUTES), 'spike'].sort())
  })
})

describe('the v2 shell on Nuxt', () => {
  it('renders the shell and the dashboard with v2\'s data-testids', async () => {
    atrium = await openAtrium(clientDir)

    for (const testid of ['atrium-shell', 'atrium-sidebar', 'atrium-nav', 'atrium-topbar', 'atrium-statusbar']) {
      await atrium.page.getByTestId(testid).first().waitFor()
    }

    expect(await atrium.page.locator('main[data-atrium-content]').count()).toBe(1)
    expect(atrium.failures).toEqual([])
    expect(atrium.errors).toEqual([])
  })

  it('renders the settings screen, a card per panel', async () => {
    atrium = await openAtrium(clientDir, { path: '/settings' })

    // The testid marks the visible card, not <UPageCard>'s overlay link
    // (which takes the card's attributes when it has `to`, and has no box
    // of its own); the card holds the link to its panel.
    const card = atrium.page.getByTestId('atrium-settings-demo')

    await card.waitFor()

    expect(await card.getByRole('link', { name: 'Shop settings' }).getAttribute('href')).toBe('/atrium/settings/demo')
    expect(atrium.failures).toEqual([])
    expect(atrium.errors).toEqual([])
  })

  it('renders a public page in the public layout, without the shell', async () => {
    atrium = await openAtrium(clientDir, { modules: ['boot'], path: '/boot/public' })

    await atrium.page.getByTestId('boot-public-page').waitFor()

    expect(await atrium.page.getByTestId('atrium-public-layout').count()).toBe(1)
    expect(await atrium.page.getByTestId('atrium-shell').count()).toBe(0)
    expect(atrium.failures).toEqual([])
    expect(atrium.errors).toEqual([])
  })
})
