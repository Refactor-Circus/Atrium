import { defineAtriumModule } from '@refactor-circus/atrium'
import { defineComponent, h, type App } from 'vue'
import type { NavigationGuardWithThis, Router } from 'vue-router'

/*
 * The boot-order fixture (AC 6, v2 D-082), built against the v2.1 SDK and
 * committed as built. It writes what it sees to `window.__atriumBootLog`:
 * its script running (before Nuxt's entry), its `setup()` (Atrium's client
 * plugin installing the modules), every guard the app adds to the router
 * after it and before the first navigation, every navigation (and whether
 * the integration guard marked it), and the app's mount. It also brings a public page, for the layout test.
 */
const log = ((window as unknown as { __atriumBootLog?: string[] }).__atriumBootLog ??= [])

log.push('boot:declared')

function watchBoot(app: App, router: Router): void {
  const addGuard = router.beforeEach.bind(router)
  let navigated = false

  // Only the guards of the boot order: those added before the first
  // navigation. Nuxt's own one-shot guards come later (scroll restoration,
  // <NuxtLayout> and <NuxtPage> while hydrating, nuxt:prefetch).
  router.beforeEach = (guard: NavigationGuardWithThis<undefined>) => {
    if (!navigated) {
      log.push('guard')
    }

    return addGuard(guard)
  }

  router.afterEach((to) => {
    navigated = true
    log.push(`navigation:${String(to.name)}${to.meta.atriumUnavailable ? ':guarded' : ''}`)
  })

  const mount = app.mount.bind(app)

  app.mount = ((...args: Parameters<App['mount']>) => {
    log.push('mount')

    return mount(...args)
  }) as App['mount']
}

// A public page (`meta.atrium.public`), which renders in the public layout.
const PublicPage = defineComponent({
  name: 'BootPublicPage',
  setup: () => () => h('div', { 'data-testid': 'boot-public-page' }, 'Public page')
})

export default defineAtriumModule({
  key: 'boot',
  integration: null,
  routes: [{ path: '/boot/public', name: 'boot-public', component: PublicPage, meta: { atrium: { public: true } } }],
  setup({ app, router }) {
    log.push('boot:setup')
    watchBoot(app, router)
  }
})
