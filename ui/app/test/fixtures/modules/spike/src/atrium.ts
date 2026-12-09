import { atriumApp, defineAtriumModule, useAtrium, useAtriumShellStore } from '@refactor-circus/atrium'
import { defineStore, getActivePinia } from 'pinia'
import * as Vue from 'vue'
import { useRouter } from 'vue-router'

/*
 * The spike's module (AC 1), built against the v2.1 SDK (shared API 2.x) and
 * committed as built. It registers a route, a widget and a screen extension,
 * and records, on `window.__atriumSpike`, what its own copies of `vue`,
 * `vue-router`, `pinia` and the SDK hand it, for the browser test to compare
 * with the Nuxt app's.
 */
const probe = ((window as unknown as { __atriumSpike?: Record<string, unknown> }).__atriumSpike ??= {})

probe.Vue = Vue

const useSpikeStore = defineStore('spike', {
  state: () => ({ visits: 0 })
})

const SpikePage = Vue.defineComponent({
  name: 'SpikePage',
  setup() {
    const store = useSpikeStore()

    store.visits++

    probe.page = {
      app: Vue.getCurrentInstance()?.appContext.app ?? null,
      router: useRouter(),
      pinia: getActivePinia() ?? null,
      store,
      shellStore: useAtriumShellStore(),
      atriumApp: atriumApp(),
      registry: useAtrium()
    }

    return () => Vue.h('div', { 'data-testid': 'spike-page' }, `Spike page, visit ${store.visits}`)
  }
})

const SpikeWidget = Vue.defineComponent({
  name: 'SpikeWidget',
  setup: () => () => Vue.h('div', { 'data-testid': 'spike-widget' }, 'Spike widget')
})

const SpikeTab = Vue.defineComponent({
  name: 'SpikeTab',
  setup: () => () => Vue.h('div', { 'data-testid': 'spike-tab' }, 'Spike tab')
})

probe.components = { page: SpikePage, widget: SpikeWidget, extension: SpikeTab }

export default defineAtriumModule({
  key: 'spike',
  integration: null,
  routes: [{ path: '/spike', name: 'spike', component: SpikePage }],
  widgets: { 'spike.widget': SpikeWidget },
  extensions: { 'spike.tab': SpikeTab },
  setup({ app, router }) {
    probe.setup = { app, router }
  }
})
