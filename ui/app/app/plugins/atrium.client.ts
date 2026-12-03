import {
  atriumI18n,
  installAtriumIcons,
  installAtriumModules,
  setAtriumApp,
  setAtriumLocale,
  useAtriumBoot,
  watchFieldRows
} from '@refactor-circus/atrium'
import { integrationGuard } from '~/utils/integration-guard'

/*
 * Atrium's boot, as the Blade page runs it (v2 D-082): the module scripts
 * the page lists ran before Nuxt's entry and declared themselves with
 * defineAtriumModule(). Here, after Nuxt's router and Pinia are installed
 * and before the router's first navigation (Nuxt's `app:created`), each
 * module whose integration is active registers its routes, components and
 * strings (one that throws is reported and skipped, `failedAtriumModules()`);
 * then the integration guard is added; then Nuxt navigates and mounts. The
 * browser test `test/browser/boot.test.ts` holds the order.
 */
export default defineNuxtPlugin({
  name: 'atrium',
  async setup(nuxtApp) {
    const boot = useAtriumBoot()
    const router = useRouter()
    const app = nuxtApp.vueApp

    app.use(atriumI18n())

    setAtriumApp(app, router)
    installAtriumIcons({ remote: boot.icons.remote })
    setAtriumLocale(boot.locale)

    await installAtriumModules(app, router)

    router.beforeEach(integrationGuard)

    // A label-less control that wrapped onto a line of its own drops its label offset (D-098).
    nuxtApp.hook('app:mounted', () => {
      const root = document.getElementById('__nuxt')

      if (root !== null) {
        watchFieldRows(root)
      }
    })
  }
})
