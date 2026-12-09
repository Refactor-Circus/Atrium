import { afterAll, beforeAll, describe, expect, inject, it } from 'vitest'
import { openAtrium, type AtriumPage } from './harness'

/*
 * The boot order of v2 D-082, kept on Nuxt (AC 6): the module scripts the
 * page lists declare themselves before Nuxt's entry runs; Atrium's client
 * plugin then installs them (skipping one whose integration is inactive,
 * reporting and skipping one that throws); then the integration guard is
 * added; then the router takes its first navigation; then the app mounts.
 *
 * The `boot` fixture module records the order from inside the page
 * (`window.__atriumBootLog`): Vitest under happy-dom cannot see Nuxt's
 * plugin order, a real browser can.
 *
 * The integration guard is added once, by Atrium's client plugin, and runs
 * on every navigation (":guarded" shows it ran on the first). The fixture
 * logs the guards added between its `setup()` and the first navigation,
 * which is the boot order. Nuxt adds one-shot guards of its own after that
 * (scroll restoration, `<NuxtLayout>` and `<NuxtPage>` while hydrating,
 * `nuxt:prefetch` on `app:mounted`); they are Nuxt's, not the boot's, so
 * the fixture leaves them out.
 */

interface PageWindow {
  __atriumBootLog?: string[]
  __atriumShared: { atrium: typeof import('@refactor-circus/atrium') }
}

const clientDir = inject('clientDir')

describe('the boot order', () => {
  let atrium: AtriumPage

  beforeAll(async () => {
    atrium = await openAtrium(clientDir, {
      modules: ['boot', 'broken', 'dormant'],
      integrations: { dormant: false },
      path: '/dormant/home'
    })
  })

  afterAll(async () => {
    await atrium?.close()
  })

  it('declares the modules, installs them, adds the guard, navigates and mounts, in that order', async () => {
    const log = await atrium.page.evaluate(() => (window as unknown as PageWindow).__atriumBootLog ?? [])

    expect(log).toEqual([
      'boot:declared',
      'broken:declared',
      'dormant:declared',
      'boot:setup',
      'broken:setup',
      'guard',
      'navigation:path:guarded',
      'mount'
    ])
  })

  it('skips the module of an inactive integration: its route never registers', async () => {
    const state = await atrium.page.evaluate(() => {
      const { atrium: sdk } = (window as unknown as PageWindow).__atriumShared
      const app = (document.querySelector('#__nuxt') as unknown as { __vue_app__: import('vue').App }).__vue_app__

      return {
        installed: [...sdk.installedAtriumModules().keys()],
        dormantRoute: app.config.globalProperties.$router.hasRoute('dormant-home')
      }
    })

    expect(state).toEqual({ installed: ['boot'], dormantRoute: false })
    await atrium.page.getByTestId('atrium-integration-unavailable').waitFor()
  })

  it('reports a module that throws with console.error and a boot-state flag, and skips it', async () => {
    const failed = await atrium.page.evaluate(() => [...(window as unknown as PageWindow).__atriumShared.atrium.failedAtriumModules().keys()])

    expect(failed).toEqual(['broken'])
    expect(atrium.errors).toHaveLength(1)
    expect(atrium.errors[0]).toContain('[atrium] The module "broken" failed to register; it was skipped.')
    expect(atrium.failures).toEqual([])
  })
})
